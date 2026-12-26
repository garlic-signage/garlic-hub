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

namespace App\Modules\Playlists\Services;

use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Helper\Serialization;
use App\Framework\Services\AbstractBaseService;
use App\Modules\Auth\UserSession;
use App\Modules\Playlists\Helper\ReleaseStatus;
use App\Modules\Playlists\Repositories\PlaylistsRepository;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;
use App\Shared\Audit\AuditAction;
use App\Shared\Audit\AuditLog;
use App\Shared\Versioning\UnitVersions;
use Throwable;

class PlaylistsService extends AbstractBaseService
{
	public function __construct(private readonly PlaylistsRepository $playlistsRepository,
								private readonly PlaylistMetricsCalculator $playlistMetricsCalculator,
								private readonly AclValidator $aclValidator,
								private readonly UserSession $userSession,
								private readonly AclGrantService $aclGrantService,
								private readonly UnitVersions $unitVersions,
								private readonly AuditLog $auditLog,
								private readonly Transactions $transactions,
								private readonly PlaylistFiles $playlistFiles,
								LoggerInterface $logger)
	{
		// @infection-ignore-all the parent only keeps the logger
		parent::__construct($logger);
	}

	/**
	 * @param array<string,mixed> $postData
	 * @throws Exception
	 * @throws UserException
	 */
	public function createNew(array $postData): int
	{
		$saveData = $this->collectDataForInsert($postData);
		// No acl checks required as every logged user can create playlists
		return (int) $this->playlistsRepository->insert($saveData);
	}


	/**
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 * @throws FrameworkException
	 */
	public function toggleShuffle(int $playlistId): array
	{
		$playlist = $this->loadPureById($playlistId);

		if ($playlist['shuffle'] === 0)
			$saveData['shuffle'] = 1;
		else
			$saveData['shuffle'] = 0;

		$saveData['release_status'] = ReleaseStatus::IN_PROGRESS->value;
		$affected            = $this->update($playlistId, $saveData);
		$playlist['shuffle'] = $saveData['shuffle']; // prevent reloading playlist with new values
		$playlistMetrics     =  $this->playlistMetricsCalculator->calculateFromPlaylistData($playlist)->toFrontendArray();

		return ['affected' => $affected, 'playlist_metrics' => $playlistMetrics];

	}

	/**
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 * @throws FrameworkException
	 */
	public function shufflePicking(int $playlistId, int $shufflePicking): array
	{
		$playlist                    = $this->loadPureById($playlistId);
		$affected                    = $this->update($playlist['playlist_id'], ['shuffle_picking' => $shufflePicking, 'release_status' => ReleaseStatus::IN_PROGRESS->value]);
		$playlist['shuffle_picking'] = $shufflePicking; // prevent reloading playlist with new values
		$playlistMetrics             =  $this->playlistMetricsCalculator->calculateFromPlaylistData($playlist)->toFrontendArray();

		return ['affected' => $affected, 'playlist_metrics' => $playlistMetrics];
	}

	/**
	 * @param array<string,mixed> $postData
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 * @throws FrameworkException
	 */
	public function updateSecure(array $postData): int
	{
		$playlistId = $postData['playlist_id'];
		$this->loadWithUserById($playlistId);
		$saveData = $this->collectDataForUpdate($postData);

		return $this->update($playlistId, $saveData);
	}

	/**
	 * @param array<string,mixed> $saveData
	 * @throws Exception
	 */
	public function update(int $playlistId, array $saveData): int
	{
		return $this->playlistsRepository->update($playlistId, $saveData);
	}

	/**
	 * A change of the content or the settings: the release starts again (see PlaylistRelease).
	 *
	 * @throws Exception
	 */
	public function markEdited(int $playlistId): void
	{
		$this->playlistsRepository->update($playlistId, ['release_status' => ReleaseStatus::IN_PROGRESS->value]);
	}

	/**
	 * The numbers for the dashboard in the scope of the list: all playlists and the ones waiting for the release.
	 *
	 * @return array{total:int, waiting:int}
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function countForDashboard(): array
	{
		$UID    = $this->userSession->getUID();
		$status = ReleaseStatus::READY->value;

		if ($this->aclValidator->isModuleAdmin($UID))
			$counts = $this->playlistsRepository->countForDashboard($status);
		elseif ($this->aclValidator->isSubAdmin($UID)) // his scope comes with the Enterprise edition, the list is empty too
			return ['total' => 0, 'waiting' => 0];
		else
		{
			$sharedIds = array_map(intval(...), $this->aclValidator->findSharedUnitIds($UID, AclSections::EDITOR));
			$counts    = $this->playlistsRepository->countForDashboard($status, $UID, $sharedIds);
		}

		return ['total' => $counts['total'], 'waiting' => $counts['with_status']];
	}

	/**
	 * @param array<string,mixed> $saveData
	 * @throws Exception
	 */
	public function updateExport(int $playlistId, array $saveData): int
	{
		return (int) $this->playlistsRepository->updateExport($playlistId, $saveData);
	}

	/**
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function delete(int $playlistId): int
	{
		// editing is not enough: an editor of a shared playlist must not delete it.
		// Whether it is used, Playlists\Orchestrator::delete() checks.
		$playlist = $this->loadCheckedPlaylist($playlistId, true);

		// before the items and versions are gone, which name the images
		$templateItemIds = $this->playlistFiles->findTemplateItemIds($playlistId);

		// the shares and versions go with the playlist or nothing goes
		$this->transactions->begin();
		try
		{
			$deleted = $this->playlistsRepository->delete($playlistId);
			if ($deleted !== 0)
			{
				$this->aclGrantService->removeUnitShares('playlists', [$playlistId]);
				$this->unitVersions->removeUnits('playlists', [$playlistId]);
				// the name: the list of the audit log finds no playlist anymore
				// @infection-ignore-all the name is text in every database
				$name = (string) ($playlist['playlist_name'] ?? '');
				$this->auditLog->record($this->userSession->getUID(), 'playlists', AuditAction::UNIT_DELETED, $playlistId, null, ['name' => $name]);
			}
			$this->transactions->commit();
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}

		// the files only after the commit: a rollback would leave a playlist without its files
		if ($deleted !== 0)
		{
			foreach ($this->playlistFiles->remove($playlistId, $templateItemIds) as $file)
				$this->logger->warning('A file of the deleted playlist ' . $playlistId . ' could not be removed: ' . $file);
		}

		return $deleted;
	}

	public function isVersioningEnabled(): bool
	{
		return $this->unitVersions->isEnabled();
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
	public function loadPlaylistForMultizone(int $playlistId): array
	{
		/** @var array{UID: int, company_id: int, playlist_id: int, layout:string, ...} $playlist */
		$playlist = $this->loadWithUserById($playlistId);

		// new playlists have no layout yet
		return Serialization::unserializeSecure($playlist['layout']);
	}

	/**
	 * @param int $playlistId
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 * @throws AccessDeniedException
	 * @throws NotFoundException
	 */
	public function loadPureById(int $playlistId): array
	{
		/** @var array{UID: int, company_id: int, playlist_id: int, ...} $playlist */
		$playlist = $this->fetchById($playlistId); // the playlist is sure not empty here
		$this->aclValidator->assertUnitAccess($this->userSession->getUID(), $playlist, false);

		return $playlist;
	}

	/**
	 * Whether the current user is an admin of the playlist: he locks its items.
	 *
	 * @param array<string,mixed> $playlist
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	public function isAdmin(array $playlist): bool
	{
		$unit = ['UID' => (int) $playlist['UID']];
		if (isset($playlist['company_id']))
			$unit['company_id'] = (int) $playlist['company_id'];

		return $this->aclValidator->isAdmin($this->userSession->getUID(), $unit);
	}

	/**
	 * A playlist which goes into another playlist, a zone or onto a player: a viewer may use it, too.
	 *
	 * @return array<string,mixed>
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function loadUsableById(int $playlistId): array
	{
		try
		{
			return $this->loadPureById($playlistId);
		}
		catch (AccessDeniedException)
		{
			if (!$this->aclValidator->isViewerWithAccessOnUnit($this->userSession->getUID(), $playlistId))
				throw new AccessDeniedException('playlists', 'playlist_not_usable', ['playlist_id' => $playlistId]);

			return $this->fetchById($playlistId);
		}
	}

	/**
	 * @return array<string,mixed>
	 * @throws Exception
	 * @throws NotFoundException
	 */
	public function fetchById(int $playlistId): array
	{
		/** @var array<string,mixed> $playlist */
		$playlist = $this->playlistsRepository->findFirstBy(['playlist_id' => $playlistId]);
		if ($playlist === [])
			throw new NotFoundException('playlists', 'playlist_not_found', ['playlist_id' => $playlistId]);

		return $playlist;
	}

	/**
	 * @return array{UID: int, company_id: int, playlist_id: int, ...}
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 * @throws AccessDeniedException
	 * @throws NotFoundException
	 */
	public function loadWithUserById(int $playlistId): array
	{
		return $this->loadCheckedPlaylist($playlistId, false);
	}

	/**
	 * @return array{UID: int, company_id: int, playlist_id: int, ...}
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 * @throws AccessDeniedException
	 * @throws NotFoundException
	 */
	private function loadCheckedPlaylist(int $playlistId, bool $forDelete): array
	{
		/** @var array{UID: int, company_id: int, playlist_id: int, ...} $playlist */
		$playlist = $this->playlistsRepository->findFirstWithUserName($playlistId);
		if ($playlist === [])
			throw new NotFoundException('playlists', 'playlist_not_found', ['playlist_id' => $playlistId]);

		$this->aclValidator->assertUnitAccess($this->userSession->getUID(), $playlist, $forDelete);

		return $playlist;
	}

	/**
	 * The name of a zone in the multizone editor: a viewer may use the playlist, too.
	 *
	 * @return array{playlist_id:int, name:mixed}
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function loadNameById(int $playlistId): array
	{
		$playlist = $this->loadUsableById($playlistId);

		return ['playlist_id' => $playlistId, 'name' => $playlist['playlist_name']];
	}

	/**
	 * @param array<string,mixed> $zones
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function saveZones(int $playlistId, array $zones): int
	{
		$playlist = $this->loadWithUserById($playlistId);
		if ($zones === [])
			return 0;

		// the playlists of the zones are played on the players of this playlist: only playlists the user may use
		foreach ($zones['zones'] ?? [] as $zone)
		{
			$zonePlaylistId = (int) ($zone['zone_playlist_id'] ?? 0);
			if ($zonePlaylistId === 0)
				continue;

			if ($zonePlaylistId === $playlistId)
				throw new TranslatableModuleException('playlists', 'invalid_zone_data', ['playlist_id' => $playlistId]);

			$this->loadUsableById($zonePlaylistId);
		}

		return $this->playlistsRepository->update($playlist['playlist_id'], ['layout' => serialize($zones), 'release_status' => ReleaseStatus::IN_PROGRESS->value]);
	}

	/**
	 * @return array{"UID": int, "company_id": int, playlist_mode: string,...}
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function loadPlaylistForEdit(int $playlistId): array
	{
		/** @var array{UID: int, company_id: int, playlist_mode: string, ...} $playlist */
		$playlist = $this->loadWithUserById($playlistId);
		$layout = Serialization::unserializeSecure($playlist['layout'] ?? null);
		if ($layout !== [])
		{
			$exploded = explode('x', $layout['resolution']);
			$playlist['screen_width'] = (int) $exploded[0];
			$playlist['screen_height'] = (int) $exploded[1];
			$playlist['layout'] = $layout;
		}
		else
			$playlist['layout'] = [];

		return $playlist;
	}

	/**
	 * @param array<string,mixed> $postData
	 * @return array<string,mixed>
	 * @throws UserException
	 */
	private function collectDataForInsert(array $postData): array
	{
		if (array_key_exists('UID', $postData))
			$saveData['UID'] = $postData['UID'];
		else
			$saveData['UID'] = $this->userSession->getUID();

		$saveData['playlist_mode'] = $postData['playlist_mode'];

		return $this->collectCommon($postData, $saveData);
	}

	/**
	 * @param array<string,mixed> $postData
	 * @return array<string,mixed>
	 */
	private function collectDataForUpdate(array $postData): array
	{
		$saveData = ['release_status' => ReleaseStatus::IN_PROGRESS->value];
		// only module admin is allowed to change UID
		if (array_key_exists('UID', $postData))
			$saveData['UID'] = $postData['UID'];

		return $this->collectCommon($postData, $saveData);
	}

	/**
	 * @param array<string,mixed> $postData
	 * @param array<string,mixed> $saveData
	 * @return array<string,mixed>
	 */
	private function collectCommon(array $postData, array $saveData): array
	{
		if (isset($postData['playlist_name']))
			$saveData['playlist_name'] = $postData['playlist_name'];

		if (isset($postData['time_limit']))
			$saveData['time_limit'] = $postData['time_limit'];

		if (isset($postData['layout']))
			$saveData['layout'] = $postData['layout'];

		return $saveData;
	}
}