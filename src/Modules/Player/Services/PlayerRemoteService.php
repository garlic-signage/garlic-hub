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
 * The remote maintenance of a player, for admins: the commands and the configuration wait in the database until the
 * player fetches them (PlayerTaskService).
 */
class PlayerRemoteService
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
		// the chosen file stays after the update: a failed download only needs the command again
		$player['firmware'] = $player['configuration']['firmware'] ?? null;

		return $player;
	}

	/**
	 * The chosen commands are pending, the others are not or no longer. The firmware is only stored: the player gets
	 * it with the command, which needs a file.
	 *
	 * @param list<string> $commands
	 * @param string $firmwareId the medium with the firmware, empty for none
	 * @return bool false when the user has no such firmware: nothing is stored then
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateCommands(int $playerId, array $commands, string $firmwareId): bool
	{
		$player  = $this->fetchPlayer($playerId);
		$others  = array_diff($player['commands'], PlayerCommands::selectable(), [PlayerCommands::UPDATE_FIRMWARE->value]);
		$pending = array_intersect($player['selectable'], $commands);
		$configuration = $player['configuration'];
		unset($configuration['firmware']);

		if ($firmwareId !== '')
		{
			// a stored one stays, also when another admin has chosen it from his directory
			$firmware = ($player['firmware']['media_id'] ?? '') === $firmwareId ? $player['firmware'] : $this->firmwareProvider->findFirmware($firmwareId);
			if ($firmware === null)
				return false;

			$configuration['firmware'] = $firmware;
			if (in_array(PlayerCommands::UPDATE_FIRMWARE->value, $commands, true))
				$pending[] = PlayerCommands::UPDATE_FIRMWARE->value;
		}

		$this->playerRepository->update($playerId, ['properties' => serialize($configuration), 'commands' => implode(',', [...$others, ...$pending])]);

		return true;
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
	public function updateConfiguration(int $playerId, string $playerName, array $configuration): void
	{
		$player   = $this->fetchPlayer($playerId);
		$commands = array_unique([...$player['commands'], PlayerCommands::UPDATE_CONFIGURATION->value]);

		$this->playerRepository->update($playerId, [
			'player_name' => $playerName,
			'properties'  => serialize(array_merge($player['configuration'], $configuration)),
			'commands'    => implode(',', $commands)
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
