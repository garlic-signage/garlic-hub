<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2026 Nikolaos Sagiadinos <garlic@saghiadinos.de>
 This file is part of the garlic-hub source code

 This program is free software: you can redistribute it and/or modify
 it under the terms of the GNU Affero General Public License, version 3,
 as published by the Free Software Foundation.

 This program is distributed in the hope that it will be useful,
 but WITHOUT ANY WARRANTY; without even the implied warranty of
 MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 GNU Affero General Public License for more details.

 You should have received a copy of the GNU Affero General Public License
 along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/
declare(strict_types=1);

namespace App\Modules\Player\Services;

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Framework\Media\DeliveryUrlBuilder;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Modules\Player\Enums\PlayerCommands;
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\Helper\Index\IndexUrl;
use App\Modules\Player\IndexCreation\Builder\TaskScheduleBuilder;
use App\Modules\Player\Repositories\PlayerIndexRepository;
use Doctrine\DBAL\Exception;

/**
 * The files a player fetches when commands are pending: the task list and its configuration. The index tells the
 * player where the task list is. A command is done for the hub when the player has fetched it: otherwise the player
 * would restart with every request.
 */
class PlayerTaskService
{
	public function __construct(private readonly PlayerIndexRepository $playerRepository,
								private readonly AdapterInterface $templateService,
								private readonly Config $config)
	{}

	/**
	 * The new configuration stays pending until the player has fetched its file, the other commands are in the list.
	 *
	 * @param array<string,mixed> $server
	 * @param bool $isFetched false when the player only asks for the headers (HEAD)
	 * @return string empty when nothing is pending
	 * @throws CoreException
	 * @throws Exception
	 */
	public function createTaskSchedule(string $uuid, array $server, bool $isFetched): string
	{
		$player   = $this->playerRepository->findPlayerByUuid($uuid);
		$commands = array_values($player['commands'] ?? []);
		$builder  = new TaskScheduleBuilder();

		if (in_array(PlayerCommands::CLEAR_WEBCACHE->value, $commands, true))
			$builder->replaceClearWebcacheBlock();
		if (in_array(PlayerCommands::CLEAR_CACHE->value, $commands, true))
			$builder->replaceClearCacheBlock();
		if (in_array(PlayerCommands::REBOOT->value, $commands, true))
			$builder->replaceRebootBlock();
		if (in_array(PlayerCommands::UPDATE_CONFIGURATION->value, $commands, true))
			$builder->replaceConfigurationBlock($this->describeConfiguration($player, $server));

		// alone in the list: a restart or a new configuration would interrupt its download
		$finished = PlayerCommands::selectable();
		if (!$builder->isReplacedSomething() && in_array(PlayerCommands::UPDATE_FIRMWARE->value, $commands, true) && isset($player['properties']['firmware']))
		{
			$builder->replaceFirmwareBlock($this->describeFirmware($player['properties']['firmware'], $server));
			$finished = [PlayerCommands::UPDATE_FIRMWARE->value];
		}

		if (!$builder->isReplacedSomething())
			return '';

		if ($isFetched && !$this->finishCommands($player, $finished))
			return '';

		return $this->templateService->render('player/configs/task_schedule.xml', $builder->getTemplate());
	}

	/**
	 * @param string $checksum the one of the task list: a configuration which was changed since then has a new task
	 * @return string empty when no configuration with this checksum is pending
	 * @throws Exception
	 */
	public function createConfiguration(string $uuid, string $checksum, bool $isFetched): string
	{
		$player = $this->playerRepository->findPlayerByUuid($uuid);
		if (!in_array(PlayerCommands::UPDATE_CONFIGURATION->value, $player['commands'] ?? [], true))
			return '';

		$configuration = $this->renderConfiguration($player);
		if (md5($configuration) !== $checksum)
			return '';

		if ($isFetched && !$this->finishCommands($player, [PlayerCommands::UPDATE_CONFIGURATION->value]))
			return '';

		return $configuration;
	}

	/**
	 * Fails when the commands were changed in the meantime: the player gets nothing and asks again with its next index.
	 *
	 * @param array<string,mixed> $player
	 * @param list<string> $finished
	 * @throws Exception
	 */
	private function finishCommands(array $player, array $finished): bool
	{
		$remaining = array_values(array_diff($player['commands'], $finished));
		if (count($remaining) === count($player['commands']))
			return true;

		return $this->playerRepository->replaceCommands((int) $player['player_id'], $player['commands'], $remaining);
	}

	/**
	 * @param array<string,mixed> $player
	 * @param array<string,mixed> $server
	 * @return array{file_url: string, file_size: int, md5_file: string}
	 * @throws CoreException
	 */
	private function describeConfiguration(array $player, array $server): array
	{
		$configuration = $this->renderConfiguration($player);
		$checksum      = md5($configuration);

		return [
			'file_url'  => $this->indexUrl($server) . '/' . $player['uuid'] . '/configuration-' . $checksum . '.xml',
			'file_size' => strlen($configuration),
			'md5_file'  => $checksum
		];
	}

	/**
	 * The player takes the file from where it takes its media, but needs the whole address.
	 *
	 * @param array{checksum: string, extension: string, size: int, md5: string} $firmware
	 * @param array<string,mixed> $server
	 * @return array{file_url: string, file_size: int, md5_file: string}
	 * @throws CoreException
	 */
	private function describeFirmware(array $firmware, array $server): array
	{
		$serverUrl = $this->config->getConfigValue('url', 'mediapool', 'content_server')
			?: (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', $this->indexUrl($server));

		return [
			'file_url'  => new DeliveryUrlBuilder($serverUrl)->mediapoolUrl($firmware['checksum'], $firmware['extension']),
			'file_size' => $firmware['size'],
			'md5_file'  => $firmware['md5']
		];
	}

	/**
	 * @param array<string,mixed> $server
	 * @throws CoreException
	 */
	private function indexUrl(array $server): string
	{
		return $this->config->getConfigValue('index_server_url', 'player') ?: IndexUrl::fromServer($server);
	}

	/**
	 * Only what is set: the player keeps its own value for the rest. The template has what its model knows.
	 * garlic-player ignores empty values, so "none" as the day ends the scheduled restarts. IAdeas write the days
	 * with a capital letter, no day ends the restarts.
	 *
	 * @param array<string,mixed> $player
	 */
	private function renderConfiguration(array $player): string
	{
		$configuration = $player['properties'];
		$model         = PlayerModel::from((int) $player['model']);
		$sections      = ['info_player_name' => [['INFO_PLAYER_NAME' => $player['player_name']]]];

		foreach (['content_url' => 'content_server_url', 'brightness' => 'brightness', 'volume' => 'volume', 'rotation' => 'rotation', 'standby_mode' => 'standby_mode'] as $key => $section)
		{
			$value = (string) ($configuration[$key] ?? '');
			if ($value !== '')
				$sections[$section] = [[strtoupper($section) => $value]];
		}

		// without a stored configuration only the name is new: the player keeps its own plan
		if (isset($configuration['reboot_days']))
		{
			$days     = $configuration['reboot_days'];
			$isGarlic = $model === PlayerModel::GARLIC;
			$sections['scheduled_reboot'] = [[
				'REBOOT_DAYS' => $isGarlic ? implode(' ', $days ?: ['none']) : ucwords(implode(' ', $days)),
				'REBOOT_TIME' => $configuration['reboot_time'] ?? ''
			]];
		}

		return $this->templateService->render('player/configs/' . $model->configurationTemplate() . '.xml', $sections);
	}
}
