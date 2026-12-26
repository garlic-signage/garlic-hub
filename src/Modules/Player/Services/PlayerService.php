<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Helper\Serialization;
use App\Modules\Auth\UserSession;
use App\Modules\Player\Repositories\PlayerRepository;
use App\Modules\Playlists\Helper\PlaylistMode;
use App\Modules\Playlists\Services\PlaylistsService;
use Doctrine\DBAL\Exception;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;
use Throwable;

/**
 * PlayerService class provides functionalities for managing players, including updating player information,
 * replacing master playlists, and fetching player data with access control validation.
 *
 * This service interacts with the PlayerRepository for data persistence, the PlaylistsService for handling
 * associated playlists, and utilizes an AclValidator for enforcing access control logic.
 */
class PlayerService
{
	/** the columns of the master data, besides the owner and the description in location_data */
	private const array MASTER_DATA_FIELDS = [
		'owner_company', 'owner_name', 'owner_phone', 'owner_fax', 'owner_mobile', 'owner_email',
		'location_name', 'location_street', 'location_country', 'location_zip', 'location_city', 'location_longitude', 'location_latitude'
	];

	private readonly PlayerRepository $playerRepository;
	private readonly PlaylistsService $playlistService;
	private readonly AclValidator $playerValidator;
	private readonly UserSession $userSession;
	private readonly AclGrantService $aclGrantService;

	public function __construct(PlayerRepository $playerRepository, PlaylistsService $playlistService, AclValidator $playerValidator, UserSession $userSession, AclGrantService $aclGrantService, private readonly Transactions $transactions, private readonly PlayerTokenService $playerTokenService)
	{
		$this->aclGrantService  = $aclGrantService;
		$this->playerRepository = $playerRepository;
		$this->playlistService  = $playlistService;
		$this->playerValidator  = $playerValidator;
		$this->userSession     = $userSession;
	}

	/**
	 * @return array<string,mixed>
	 * @throws Exception
	 */
	public function findAllForDashboard(): array
	{
		$zero = ['active' => 0, 'inactive' => 0, 'pending' => 0];
		$UID  = $this->userSession->getUID();

		// the same scope as the list of the players
		if ($this->playerValidator->isModuleAdmin($UID))
			$ret = $this->playerRepository->findAllForDashboard();
		elseif ($this->playerValidator->isSubAdmin($UID)) // his scope comes with the Enterprise edition, the list is empty too
			return $zero;
		else
		{
			$sharedIds = array_map(intval(...), $this->playerValidator->findSharedUnitIds($UID, AclSections::EDITOR));
			$ret = $this->playerRepository->findAllForDashboard($UID, $sharedIds);
		}

		if (empty($ret))
			return $zero;

		// the sums of a table without players are NULL, the dashboard shows 0
		$ret = [
			'active'   => (int) ($ret['active'] ?? 0),
			'inactive' => (int) ($ret['inactive'] ?? 0),
			'pending'  => (int) ($ret['pending'] ?? 0),
		];

		return $ret;
	}

	/**
	 * @param array{api_endpoint?: string, is_intranet?: int, ...} $saveData
	 * @throws Exception
	 */
	public function updatePlayer(int $playerId, array $saveData): int
	{
		// the caller may have checked the rights already, a method which writes does not rely on that
		$player = $this->fetchPlayerForAdmin($playerId);

		// the token of the old device must not go to the new address
		if (isset($saveData['api_endpoint']) && $saveData['api_endpoint'] !== ($player['api_endpoint'] ?? ''))
			$this->playerTokenService->deleteToken($playerId);

		return $this->playerRepository->update($playerId, $this->collectData($saveData));
	}

	/**
	 * The player with the name of its owner and the description of its location as text.
	 * Only an admin gives a player to another user, an editor of a shared player changes the location.
	 *
	 * @return array<string,mixed>
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function fetchMasterData(int $playerId): array
	{
		$this->fetchAclCheckedPlayerData($playerId);

		$player = $this->playerRepository->findFirstWithUserName($playerId);
		$owner  = ['UID' => (int) ($player['UID'] ?? 0), 'company_id' => (int) ($player['company_id'] ?? 0)];

		$player['location_description'] = Serialization::unserializeSecure($player['location_data'] ?? null)['description'] ?? '';
		$player['can_change_owner']     = $this->playerValidator->isAdmin($this->userSession->getUID(), $owner);

		return $player;
	}

	/**
	 * The master data for the form of another player: only what the form has.
	 *
	 * @return array{owner: array{UID: int, username: string}, master_data: array<string,string>}
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function fetchMasterDataToCopy(int $playerId): array
	{
		$player     = $this->fetchMasterData($playerId);
		$masterData = [];
		foreach ([...self::MASTER_DATA_FIELDS, 'location_description'] as $field)
			$masterData[$field] = (string) ($player[$field] ?? '');

		return ['owner' => ['UID' => (int) $player['UID'], 'username' => (string) ($player['username'] ?? '')], 'master_data' => $masterData];
	}

	/**
	 * The players the user may edit.
	 *
	 * @return list<array{id: int, name: string}>
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	public function findEditableByName(string $name): array
	{
		$result = [];
		foreach ($this->playerRepository->findByName($name, $this->findEditableIds()) as $player)
			$result[] = ['id' => (int) $player['player_id'], 'name' => (string) $player['player_name']];

		return $result;
	}

	/**
	 * All players the user may edit.
	 *
	 * @return array<string,array{player_id: int, name: string, location: string}> UUID => player
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	public function findEditable(): array
	{
		$result = [];
		foreach ($this->playerRepository->findLocations($this->findEditableIds()) as $player)
		{
			$location = implode(', ', array_filter([(string) $player['location_name'], (string) $player['location_city']], static fn(string $text): bool => $text !== ''));

			$result[(string) $player['uuid']] = ['player_id' => (int) $player['player_id'], 'name' => (string) $player['player_name'], 'location' => $location];
		}

		return $result;
	}

	/**
	 * The own players and the shared ones, like the list.
	 *
	 * @return list<int>|null null for all
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	private function findEditableIds(): ?array
	{
		$UID = $this->userSession->getUID();

		if ($this->playerValidator->isModuleAdmin($UID))
			return null;

		$sharedIds = array_map(intval(...), $this->playerValidator->findSharedUnitIds($UID, AclSections::EDITOR));

		return array_values(array_unique([...$this->playerRepository->findIdsByOwner($UID), ...$sharedIds]));
	}

	/**
	 * @param array<string,mixed> $masterData
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateMasterData(int $playerId, array $masterData): int
	{
		// the caller may have checked the rights already, a method which writes does not rely on that
		$player = $this->fetchMasterData($playerId);

		$saveData = array_intersect_key($masterData, array_flip(self::MASTER_DATA_FIELDS));
		if (isset($masterData['location_description']))
			$saveData['location_data'] = serialize(['description' => $masterData['location_description']]);

		if ($player['can_change_owner'] === true && isset($masterData['UID']))
			$saveData['UID'] = $masterData['UID'];

		return $this->playerRepository->update($playerId, $saveData);
	}

	/**
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function delete(int $playerId): int
	{
		// editing is not enough: an editor of a shared player must not delete it
		$this->loadCheckedPlayer($playerId, true);

		// the shares go with the player or nothing goes
		$this->transactions->begin();
		try
		{
			$deleted = $this->playerRepository->delete($playerId);
			if ($deleted > 0)
				$this->aclGrantService->removeUnitShares('player', [$playerId]);

			$this->transactions->commit();
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}

		return $deleted;
	}

	/**
	 * @return array{affected:int, playlist_name:string, is_intranet:int}
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function replaceMasterPlaylist(int $playerId, int $playlistId): array
	{
		$this->fetchAclCheckedPlayerData($playerId);

		$playlistName = '';
		$isIntranet   = 0;
		if ($playlistId > 0)
		{
			// a viewer of the playlist may put it onto his player
			$playlist = $this->playlistService->loadUsableById($playlistId);
			if ($playlist['playlist_mode'] !==  PlaylistMode::MASTER->value && $playlist['playlist_mode'] !==  PlaylistMode::MULTIZONE->value)
				throw new TranslatableModuleException('player', 'playlist_not_master', ['playlist_name' => (string) $playlist['playlist_name']]);

			$playlistName = (string) $playlist['playlist_name'];
			$isIntranet   = (int) ($playlist['is_intranet'] ?? 0);
		}
		$affected = $this->playerRepository->update($playerId, ['playlist_id' => $playlistId]);

		return ['affected' => $affected, 'playlist_name' => $playlistName, 'is_intranet' => $isIntranet];
	}

	/**
	 * @return array<string,mixed>
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function fetchAclCheckedPlayerData(int $playerId): array
	{
		return $this->loadCheckedPlayer($playerId, false);
	}

	/**
	 * The player for its remote maintenance: that is for the admins only, an editor of a shared player has no access.
	 *
	 * @return array<string,mixed>
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function fetchPlayerForAdmin(int $playerId): array
	{
		$player = $this->fetchAclCheckedPlayerData($playerId);
		if (!$this->isAdminOf($player))
			throw new AccessDeniedException('player', 'player_not_editable', ['player_id' => $playerId]);

		return $player;
	}

	/**
	 * @param array<string,mixed> $player
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function isAdminOf(array $player): bool
	{
		return $this->playerValidator->isAdmin($this->userSession->getUID(), ['UID' => (int) $player['UID'], 'company_id' => (int) ($player['company_id'] ?? 0)]);
	}

	/**
	 * For the context menu: may the user delete the player?
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function isDeletable(int $playerId): bool
	{
		try
		{
			$this->loadCheckedPlayer($playerId, true);
			return true;
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return false;
		}
	}

	/**
	 * @return array<string,mixed>
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	private function loadCheckedPlayer(int $playerId, bool $forDelete): array
	{
		$player = $this->playerRepository->findFirstById($playerId);
		if ($player === [])
			throw new NotFoundException('player', 'player_not_found', ['player_id' => $playerId]);

		/** @var array{UID: int, company_id: int, player_id: int, ...} $player */
		$this->playerValidator->assertUnitAccess($this->userSession->getUID(), $player, $forDelete);

		return $player;
	}

	/**
	 * @param array<string, int|string> $saveData
	 * @return array<string, int|string>
	 */
	private function collectData(array $saveData): array
	{
		$ret = [];
		if (isset($saveData['api_endpoint']))
			$ret['api_endpoint'] = $saveData['api_endpoint'];
		if (isset($saveData['is_intranet']))
			$ret['is_intranet'] = $saveData['is_intranet'];

		return $ret;
	}

}