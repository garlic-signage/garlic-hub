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

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\UserException;
use App\Framework\Helper\Serialization;
use App\Modules\Player\Enums\PlayerCommands;
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\Repositories\PlayerRepository;
use Doctrine\DBAL\Exception;

/**
 * The remote maintenance of a player, for admins: the commands and the configuration wait in the database until the
 * player fetches them (PlayerTaskService).
 */
class PlayerRemoteService
{
	public function __construct(private readonly PlayerService $playerService,
								private readonly PlayerRepository $playerRepository)
	{}

	/**
	 * The player with its commands as a list and its configuration as an array.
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
		$player['configuration'] = Serialization::unserializeSecure($player['properties'] ?? null);
		// the only model whose task list the hub writes so far
		$player['has_tasks']     = (int) $player['model'] === PlayerModel::GARLIC->value;

		return $player;
	}

	/**
	 * The chosen commands are pending, the others are not or no longer.
	 *
	 * @param list<string> $commands
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateCommands(int $playerId, array $commands): void
	{
		$player  = $this->fetchPlayer($playerId);
		$others  = array_diff($player['commands'], PlayerCommands::selectable());
		$pending = array_intersect(PlayerCommands::selectable(), $commands);

		$this->playerRepository->update($playerId, ['commands' => implode(',', [...$others, ...$pending])]);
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
}
