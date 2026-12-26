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

namespace App\Modules\Playlists\Services;

use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\UserException;
use App\Modules\Auth\UserSession;
use App\Modules\Playlists\Helper\ItemFlags;
use App\Modules\Playlists\Helper\ItemType;
use App\Modules\Playlists\Helper\ReleaseStatus;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Repositories\PlaylistsRepository;
use App\Shared\Audit\AuditAction;
use App\Shared\Audit\AuditLog;
use App\Shared\Versioning\UnitVersions;
use Doctrine\DBAL\Exception;
use JsonException;
use Throwable;

/**
 * The versions of a playlist: every export records the exported state, the settings of the playlist and its items.
 * A restore puts the items back with their ids, as triggers, conditional play and the images of
 * template items point to them. Items whose media or nested playlist is gone are left out.
 */
class PlaylistVersionsService
{
	private const string MODULE_NAME = 'playlists';
	// what the composer changes, not the name, the owner or the mode
	private const array PLAYLIST_FIELDS = ['time_limit', 'shuffle', 'shuffle_picking', 'fill_default', 'layout', 'external_playlist_link'];

	public function __construct(
		private readonly PlaylistsService $playlistsService,
		private readonly PlaylistsRepository $playlistsRepository,
		private readonly ItemsRepository $itemsRepository,
		private readonly UnitVersions $unitVersions,
		private readonly Transactions $transactions,
		private readonly UserSession $userSession,
		private readonly AuditLog $auditLog
	) {}

	public function isEnabled(): bool
	{
		return $this->unitVersions->isEnabled();
	}

	/**
	 * @param array<string,mixed> $playlist the exported playlist
	 * @throws Exception
	 * @throws JsonException
	 * @throws UserException
	 */
	public function recordExport(array $playlist): void
	{
		$this->unitVersions->record(self::MODULE_NAME, (int) $playlist['playlist_id'], $this->userSession->getUID(), $this->snapshot($playlist));
	}

	/**
	 * Also while the versioning is off: the versions stay readable until the playlist is deleted, like the audit log.
	 *
	 * @return list<array{version:int, created_at:string, username:string}> the newest first
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function findVersions(int $playlistId): array
	{
		$this->playlistsService->loadWithUserById($playlistId);

		return $this->unitVersions->findVersions(self::MODULE_NAME, $playlistId);
	}

	/**
	 * The current state becomes a version first: a restore can be undone. The playlist is not exported.
	 *
	 * @return list<string> the names of the items which were left out
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws NotFoundException
	 * @throws Throwable
	 * @throws UserException
	 */
	public function restoreVersion(int $playlistId, int $version): array
	{
		$playlist = $this->playlistsService->loadWithUserById($playlistId);
		$snapshot = $this->unitVersions->findSnapshot(self::MODULE_NAME, $playlistId, $version);
		if ($snapshot === null || !is_array($snapshot['playlist'] ?? null) || !is_array($snapshot['items'] ?? null))
			throw new NotFoundException(self::MODULE_NAME, 'version_not_found', ['playlist_id' => $playlistId, 'version' => $version]);

		$this->assertNoLockedItems($playlist);

		$this->transactions->begin();
		try
		{
			$this->unitVersions->record(self::MODULE_NAME, $playlistId, $this->userSession->getUID(), $this->snapshot($playlist));

			$snapshotItems     = array_values(array_filter($snapshot['items'], 'is_array'));
			[$items, $omitted] = $this->splitItems($playlistId, $snapshotItems);
			$this->itemsRepository->deleteBy(['playlist_id' => $playlistId]);
			$this->insertItems($playlistId, $items, $this->firstPosition($snapshotItems));
			// a restore is a change: the release starts again
			$this->playlistsRepository->update($playlistId, array_intersect_key($snapshot['playlist'], array_flip(self::PLAYLIST_FIELDS)) + ['release_status' => ReleaseStatus::IN_PROGRESS->value]);

			$this->auditLog->record($this->userSession->getUID(), self::MODULE_NAME, AuditAction::VERSION_RESTORED, $playlistId, null, ['version' => $version]);
			$this->transactions->commit();
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}

		return $omitted;
	}

	/**
	 * A restore replaces all items, also the ones an admin locked.
	 *
	 * @param array<string,mixed> $playlist
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	private function assertNoLockedItems(array $playlist): void
	{
		if ($this->playlistsService->isAdmin($playlist))
			return;

		foreach ($this->itemsRepository->findAllByPlaylistId((int) $playlist['playlist_id']) as $item)
		{
			if (ItemFlags::locked->isIn((int) $item['flags']))
				throw new AccessDeniedException(self::MODULE_NAME, 'item_is_locked', ['item_id' => $item['item_id']]);
		}
	}

	/**
	 * @param array<string,mixed> $playlist
	 * @return array{playlist: array<string,mixed>, items: list<array<string,mixed>>}
	 * @throws Exception
	 */
	private function snapshot(array $playlist): array
	{
		$items = [];
		foreach ($this->itemsRepository->findAllByPlaylistId((int) $playlist['playlist_id']) as $item)
		{
			// the database sets it
			unset($item['last_update']);
			$items[] = $item;
		}

		return ['playlist' => array_intersect_key($playlist, array_flip(self::PLAYLIST_FIELDS)), 'items' => $items];
	}

	/**
	 * Media which are marked as deleted still exist. Templates items have their own content, external
	 * resources are not checked. A nested playlist which contains this playlist by now is left out, too:
	 * the nesting would be endless.
	 *
	 * @param list<array<mixed>> $items
	 * @return array{list<array<mixed>>, list<string>} the items to restore and the names of the ones left out
	 * @throws Exception
	 */
	private function splitItems(int $playlistId, array $items): array
	{
		$checksums   = [];
		$playlistIds = [];
		foreach ($items as $item)
		{
			if (($item['item_type'] ?? '') === ItemType::MEDIAPOOL->value)
				// @infection-ignore-all the checksum is text in every database
				$checksums[] = (string) ($item['file_resource'] ?? '');
			// @infection-ignore-all ids of other types would only be looked up, nothing compares them
			elseif (($item['item_type'] ?? '') === ItemType::PLAYLIST->value)
				$playlistIds[] = (int) ($item['file_resource'] ?? 0);
		}

		// @infection-ignore-all doubles and keys do not change the result of the query
		$existingChecksums = $this->itemsRepository->findExistingChecksums(array_values(array_unique($checksums)));
		// @infection-ignore-all doubles and keys do not change the result of the query
		$existingPlaylists = $this->playlistsRepository->findExistingIds(array_values(array_unique($playlistIds)));

		$nesting = new PlaylistNesting($this->itemsRepository);
		$kept    = [];
		$omitted = [];
		foreach ($items as $item)
		{
			// @infection-ignore-all every item has a resource
			$nestedId = (int) ($item['file_resource'] ?? 0);
			$exists   = match ($item['item_type'] ?? '')
			{
				ItemType::MEDIAPOOL->value => in_array((string) ($item['file_resource'] ?? ''), $existingChecksums, true),
				ItemType::PLAYLIST->value  => in_array($nestedId, $existingPlaylists, true) && !$nesting->wouldRecurse($playlistId, $nestedId),
				default                    => true
			};

			if ($exists)
				$kept[] = $item;
			else
				// @infection-ignore-all the name is text in every database
				$omitted[] = is_scalar($item['item_name'] ?? null) ? (string) $item['item_name'] : '';
		}

		return [$kept, $omitted];
	}

	/**
	 * The position of the first item of the snapshot, also when it is left out: the positions count from it.
	 *
	 * @param list<array<mixed>> $items
	 */
	private function firstPosition(array $items): int
	{
		// @infection-ignore-all the positions are numbers in every snapshot
		$orders = array_map(static fn(array $item): int => is_numeric($item['item_order'] ?? null) ? (int) $item['item_order'] : 0, $items);
		if ($orders === [])
			// @infection-ignore-all without items the first position is not used
			return 1;

		return min($orders);
	}

	/**
	 * In the order of the snapshot, without gaps of the left out items.
	 *
	 * @param list<array<mixed>> $items
	 * @throws Exception
	 */
	private function insertItems(int $playlistId, array $items, int $first): void
	{
		$itemIds = array_map(static fn(array $item): int => is_numeric($item['item_id'] ?? null) ? (int) $item['item_id'] : 0, $items);
		// @infection-ignore-all the 0 and the keys do not change the result of the query
		$taken   = $this->itemsRepository->findItemIdsOfOtherPlaylists($playlistId, array_values(array_filter($itemIds)));
		$columns = $this->itemsRepository->findColumnNames();

		foreach ($items as $position => $item)
		{
			$row = [];
			foreach ($item as $field => $value)
			{
				if (in_array($field, $columns, true))
					$row[$field] = $value;
			}
			$row['playlist_id'] = $playlistId;
			$row['item_order']  = $first + $position;
			if (in_array($itemIds[$position], $taken, true) || $itemIds[$position] === 0)
				unset($row['item_id']);

			$this->itemsRepository->insert($row);
		}
	}
}
