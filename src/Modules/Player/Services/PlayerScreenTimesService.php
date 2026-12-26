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
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\Helper\ScreenTimes\ScreenTimes;
use App\Modules\Player\Repositories\PlayerRepository;
use Doctrine\DBAL\Exception;

/**
 * The screen times of a player, for everybody who may edit it. The next index of the player has them.
 */
readonly class PlayerScreenTimesService
{
	public function __construct(private PlayerService $playerService, private PlayerRepository $playerRepository) {}

	/**
	 * @return array{player_id:int, player_name:string, has_playlist:bool, screen_times:ScreenTimes}|null null when there is
	 *         no such player for the user or its model has no screen times
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function findPlayer(int $playerId): ?array
	{
		try
		{
			$player = $this->playerService->fetchAclCheckedPlayerData($playerId);
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return null;
		}

		if (PlayerModel::tryFrom((int) $player['model'])?->hasScreenTimes() !== true)
			return null;

		return [
			'player_id'    => $playerId,
			'player_name'  => (string) $player['player_name'],
			'has_playlist' => (int) $player['playlist_id'] > 0,
			'screen_times' => ScreenTimes::fromStored(Serialization::unserializeSecure($player['screen_times'] ?? null))
		];
	}

	/**
	 * @param ScreenTimes|null $screenTimes null when the screen is always on
	 * @return bool false when the user may not change this player
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function save(int $playerId, ?ScreenTimes $screenTimes): bool
	{
		if ($this->findPlayer($playerId) === null)
			return false;

		$this->playerRepository->update($playerId, ['screen_times' => $screenTimes === null ? null : serialize($screenTimes->toArray())]);

		return true;
	}
}
