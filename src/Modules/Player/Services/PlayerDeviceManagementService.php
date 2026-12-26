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
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\UserException;
use App\Framework\Helper\Serialization;
use App\Modules\Player\Enums\PlayerCommands;
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\Repositories\PlayerRepository;
use App\Shared\Firmware\FirmwareProvider;
use Doctrine\DBAL\Exception;

/**
 * The device management of a player, for admins: the commands and the configuration wait in the database until the
 * player fetches them (PlayerTaskService).
 */
class PlayerDeviceManagementService
{
	public function __construct(private readonly PlayerService $playerService,
								private readonly PlayerRepository $playerRepository,
								private readonly FirmwareProvider $firmwareProvider,
								private readonly Config $config)
	{}

	/**
	 * The player with its commands and reports as lists and its configuration as an array.
	 *
	 * @return array<string,mixed>
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function fetchPlayer(int $playerId): array
	{
		$player = $this->playerService->fetchPlayerForAdmin($playerId);

		$player['commands']      = array_values(array_filter(explode(',', (string) $player['commands'])));
		$player['reports']       = array_values(array_filter(explode(',', (string) $player['reports'])));
		$player['configuration'] = Serialization::unserializeSecure($player['properties'] ?? null);

		$model          = PlayerModel::tryFrom((int) $player['model']) ?? PlayerModel::UNKNOWN;
		$isMaintainable = $model !== PlayerModel::GARLIC || $this->hasSupervisor((string) $player['firmware']);
		$player['selectable']          = $isMaintainable ? $model->commands() : [];
		$player['selectable_reports']  = $this->config->isSwitchOn('enabled', 'player', 'Reports') ? $model->reports() : [];
		$player['has_configuration']   = $isMaintainable && $model->configurationTemplate() !== '';
		$player['has_rotation']        = $model->hasRotation();
		$player['has_standby_mode']    = $model->hasStandbyMode();
		// the same task for every player: what is in the file is a matter of the player and its supervisor
		$player['has_firmware']        = $isMaintainable && $model !== PlayerModel::UNKNOWN;
		// what the player told with its last request
		$player['running_firmware']    = (string) $player['firmware'];
		// the chosen file stays after the update: a failed download only needs the command again
		$player['firmware'] = $player['configuration']['firmware'] ?? null;

		return $player;
	}

	/**
	 * The command is pending until the player fetches it. The one for the firmware needs a file, which is stored with it.
	 *
	 * @param string $firmwareId the medium with the firmware, only for its command
	 * @return bool false when the player does not know the command or the user has no such firmware: nothing is stored then
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function giveCommand(int $playerId, string $command, string $firmwareId): bool
	{
		$player = $this->fetchPlayer($playerId);
		if (!in_array($command, $this->commandsOf($player), true))
			return false;

		$fields = ['commands' => implode(',', array_unique([...$player['commands'], $command]))];
		if ($command === PlayerCommands::UPDATE_FIRMWARE->value)
		{
			// a stored one stays, also when another admin has chosen it from his directory
			$firmware = ($player['firmware']['media_id'] ?? '') === $firmwareId ? $player['firmware'] : $this->firmwareProvider->findFirmware($firmwareId);
			if ($firmware === null)
				return false;

			$fields['properties'] = serialize(['firmware' => $firmware] + $player['configuration']);
		}

		$this->playerRepository->update($playerId, $fields);

		return true;
	}

	/**
	 * @return bool false when the command is not pending any more: the player has fetched it
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function cancelCommand(int $playerId, string $command): bool
	{
		$player = $this->fetchPlayer($playerId);
		if (!in_array($command, array_intersect($this->commandsOf($player), $player['commands']), true))
			return false;

		// only when the player fetched nothing since the commands were read
		return $this->playerRepository->updateWithWhere(
			['commands' => implode(',', array_diff($player['commands'], [$command]))],
			['player_id' => $playerId, 'commands' => implode(',', $player['commands'])]
		) === 1;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return list<string>
	 */
	private function commandsOf(array $player): array
	{
		$commands = (PlayerModel::tryFrom((int) $player['model']) ?? PlayerModel::UNKNOWN)->commands();

		// has_firmware is false without a supervisor, then there is no command at all
		return $player['has_firmware'] ? [...$commands, PlayerCommands::UPDATE_FIRMWARE->value] : [];
	}

	/**
	 * What every player has, also without a supervisor: the name in the hub and the seconds until it asks for its index
	 * again. A player with a configuration gets the new name, too.
	 *
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateGeneral(int $playerId, string $playerName, int $refresh): void
	{
		$player = $this->fetchPlayer($playerId);
		$fields = ['player_name' => $playerName, 'refresh' => $refresh];
		if ($player['has_configuration'] && $playerName !== $player['player_name'])
			$fields['commands'] = implode(',', array_unique([...$player['commands'], PlayerCommands::UPDATE_CONFIGURATION->value]));

		$this->playerRepository->update($playerId, $fields);
	}

	/**
	 * @param array<string,mixed> $configuration
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateConfiguration(int $playerId, array $configuration): void
	{
		$player   = $this->fetchPlayer($playerId);
		$commands = array_unique([...$player['commands'], PlayerCommands::UPDATE_CONFIGURATION->value]);

		$this->playerRepository->update($playerId, [
			'properties' => serialize(array_merge($player['configuration'], $configuration)),
			'commands'   => implode(',', $commands)
		]);
	}

	/**
	 * The next index of the player names the chosen reports.
	 *
	 * @param list<string> $reports
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateReports(int $playerId, array $reports): void
	{
		$player = $this->fetchPlayer($playerId);

		$this->playerRepository->update($playerId, ['reports' => implode(',', array_intersect($player['selectable_reports'], $reports))]);
	}

	/**
	 * garlic-player tells its supervisor behind the version, whatever its name is: garlic-android/v2.0.0Lphilips-FB01.09.
	 * Without one nobody restarts the device or installs a firmware.
	 */
	private function hasSupervisor(string $firmware): bool
	{
		return preg_match('#/.*L.#', $firmware) === 1;
	}
}
