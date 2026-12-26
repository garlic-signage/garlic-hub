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

use App\Framework\Config\Config;
use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Services\AbstractBaseService;
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\Playlists\Helper\Compose\ItemPreviewResolver;
use App\Modules\Playlists\Helper\Compose\ItemThumbnailResolver;
use App\Modules\Playlists\Helper\ItemDatasource;
use App\Modules\Playlists\Helper\ItemFlags;
use App\Modules\Playlists\Helper\ItemType;
use App\Modules\Playlists\Helper\PlaylistProperties;
use App\Modules\Playlists\Repositories\ItemsRepository;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;
use Throwable;

/**+
 * Todo Concept:
 * Adding, deleting or duration change playlist needs to check for time limit directly
 * Exporting will set recursively item times and should stop, if a higher leveled playlist time limit will exceed
 */
class ItemsService extends AbstractBaseService
{

	public function __construct(private readonly ItemsRepository           $itemsRepository,
								private readonly Transactions              $transactions,
								private readonly MediaService              $mediaService,
								private readonly PlaylistsService          $playlistsService,
								private readonly PlaylistMetricsCalculator $playlistMetricsCalculator,
								private readonly ItemThumbnailResolver     $itemThumbnailResolver,
								private readonly ItemPreviewResolver       $itemPreviewResolver,
								LoggerInterface                            $logger)
	{
		// @infection-ignore-all the parent only keeps the logger
		parent::__construct($logger);
	}

	/**
	 * @return list<array{item_id:int, item_name:string}>
	 * @throws Exception
	 */
	public function findMediaInPlaylist(int $playlistId): array
	{
		return $this->itemsRepository->findMediaInPlaylistId($playlistId);
	}

	/**
	 * @return array<string,mixed>
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function fetchItemById(int $itemId): array
	{
		$item = $this->findItem($itemId);

		$destinationPlaylist = $this->playlistsService->loadPureById($item['playlist_id']); // check rights

		switch ($item['item_type'])
		{
			case ItemType::MEDIAPOOL->value:
				$media = $this->mediaService->fetchMediaByChecksum($item['file_resource']);
				if (empty($media))
					throw new NotFoundException('playlists', 'item_not_found', ['item_id' => $itemId]);

				$item['config_data'] = $media['config_data'];
				if (str_starts_with($item['mimetype'], 'video/') && $media['metadata']['duration'] > 0)
					$item['default_duration'] = $media['metadata']['duration'];
				else
					$item['default_duration'] = $this->playlistMetricsCalculator->getDefaultDuration();
				break;
			case ItemType::PLAYLIST->value:
				$playlist = $this->playlistsService->fetchById((int) $item['file_resource']); // check rights
				$defaultDuration = $this->playlistMetricsCalculator->calculateFromPlaylistData($playlist)->duration;
				$item['default_duration'] = $playlist['time_limit'] > 0 ? min($defaultDuration, $playlist['time_limit']) : $defaultDuration;
				break;
			case ItemType::TEMPLATE->value:
				$item['playlist_name'] = $destinationPlaylist['playlist_name'];
			default:
				$item['default_duration'] = $this->playlistMetricsCalculator->getDefaultDuration();
		}

		return $item;
	}

	/**
	 * @return array<string,mixed>
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function loadItemsByPlaylistIdForComposer(int $playlistId): array
	{

		$playlistData  = $this->playlistsService->loadPureById($playlistId); // checks rights, too
		$isAdmin       = $this->playlistsService->isAdmin($playlistData);
		$items         = [];
		// the join brings the thumbnail format of the mediapool files, channels are not built: the core edition
		$result        = $this->itemsRepository->findAllByPlaylistIdWithJoins($playlistId, Config::PLATFORM_EDITION_CORE);

		foreach($result as $value)
		{
			$thumbnail = $this->itemThumbnailResolver->resolve($value);
			if ($thumbnail === null)
				continue;

			$value['paths']['thumbnail'] = $thumbnail['path'];
			$value['urls']['thumbnail']  = $thumbnail['url'];
			$value['is_locked']          = !$isAdmin && ItemFlags::locked->isIn((int) $value['flags']);
			$items[] = $value;
		}

		$playlistMetrics = $this->playlistMetricsCalculator->calculateFromPlaylistData($playlistData)->toFrontendArray();

		return ['playlist_metrics' =>  $playlistMetrics, 'playlist' => PlaylistProperties::fromStored($playlistData['properties'] ?? null)->toValues() + $playlistData, 'items' => $items];
	}

	/**
	 * What the preview of the playlist shows, in the order of the playlist. Called when the preview opens:
	 * the order, the widget values and the signatures are the current ones.
	 *
	 * @return list<array{item_id:int, item_name:string, thumbnail:string, type:string, url:string, playlist_id:int}>
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function loadPreviewByPlaylistId(int $playlistId): array
	{
		$this->playlistsService->loadPureById($playlistId); // checks rights, too

		$preview = [];
		// with the extension of the mediapool file, the preview needs no channel data: the edition without channels
		foreach ($this->itemsRepository->findAllByPlaylistIdWithJoins($playlistId, Config::PLATFORM_EDITION_CORE) as $item)
		{
			$thumbnail = $this->itemThumbnailResolver->resolve($item);
			if ($thumbnail === null) // the composer does not show it either
				continue;

			$item['paths']['thumbnail'] = $thumbnail['path'];
			$item['urls']['thumbnail']  = $thumbnail['url'];
			$resolved = $this->itemPreviewResolver->resolve($item);

			// @infection-ignore-all the casts are for databases which give text, ours gives numbers
			[$itemId, $itemName] = [(int) $item['item_id'], (string) $item['item_name']];
			$preview[] = [
				'item_id'     => $itemId,
				'item_name'   => $itemName,
				'thumbnail'   => $thumbnail['url'],
				'type'        => $resolved['type'],
				'url'         => $resolved['url'],
				'playlist_id' => $item['item_type'] === ItemType::PLAYLIST->value ? (int) $item['file_resource'] : 0,
			];
		}

		return $preview;
	}

	/**
     */
	public function updateField(mixed $itemId, string $fieldName, string|int $fieldValue): int
	{
		// @infection-ignore-all the column gives the value its type, a number stays a number
		$saveData = [$fieldName => (string) $fieldValue];

		return $this->update($itemId, $saveData);
	}

    /**
     * @param int $itemId
     * @param array<string,mixed> $saveData
     * @return int
     * @throws CoreException
     * @throws Exception
     * @throws FrameworkException
     * @throws ModuleException
     */
	public function update(int $itemId, array $saveData): int
	{
		$item = $this->findItem($itemId);

		$playlist = $this->playlistsService->loadPureById($item['playlist_id']); // will check for rights
		$this->assertNotLocked($itemId, (int) $item['flags'], $playlist);

		$affected = $this->itemsRepository->update($itemId, $saveData);
		$this->playlistsService->markEdited((int) $item['playlist_id']);

		return $affected;
	}


	/**
	 * @return int|null the stored duration, which can be shorter than the wanted one because of time limits,
	 *                  null when the database did not change the item
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws FrameworkException
	 * @throws Exception
	 */
	public function updateItemDuration(int $itemId, int $wantedDuration): ?int
	{
		$item = $this->findItem($itemId);

		$playlist = $this->playlistsService->loadPureById($item['playlist_id']); // will check for rights
		$this->assertNotLocked($itemId, (int) $item['flags'], $playlist);
		// the player would never come to the next item
		if ($wantedDuration === 0 && $item['datasource'] === ItemDatasource::STREAM->value)
			throw new TranslatableModuleException('playlists', 'stream_needs_duration');

		// if an item is a playlist, we need to get this limit first
		if ($item['item_type'] === ItemType::PLAYLIST->value)
		{
			$itemPlaylist = $this->playlistsService->fetchById((int) $item['file_resource']);
			$wantedDuration   = $this->playlistMetricsCalculator->calculateRemainingDuration($itemPlaylist, $wantedDuration);
		}

		$itemDuration = $this->playlistMetricsCalculator->calculateRemainingDuration($playlist, $wantedDuration);
		// @infection-ignore-all the item exists, SQLite counts it also when the value stays
		if ($this->itemsRepository->update($itemId, ['item_duration' => $itemDuration]) === 0)
			return null;

		$this->playlistsService->markEdited((int) $item['playlist_id']);

		return $itemDuration;
	}



	/**
	 * @param array<int,string> $itemsOrder
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function updateItemOrder(int $playlistId, array $itemsOrder): void
	{
		$this->transactions->begin();
		try
		{
			$this->playlistsService->loadPureById($playlistId); // will check for rights

			// the item ids come from the client: only items of this playlist may be touched
			// @infection-ignore-all the casts are for databases which give text, ours gives numbers
			$playlistItemIds = array_map('intval', array_column($this->itemsRepository->findAllByPlaylistId($playlistId), 'item_id'));
			foreach ($itemsOrder as $itemId)
			{
				if (!in_array((int) $itemId, $playlistItemIds, true))
					throw new NotFoundException('playlists', 'item_not_found', ['item_id' => $itemId]);
			}

			foreach ($itemsOrder as $key => $itemId)
			{
				if ($this->itemsRepository->updateItemOrder((int)$itemId, $key) === 0)
					throw new TranslatableModuleException('playlists', 'item_order_not_updated', ['item_id' => $itemId]);
			}
			$this->playlistsService->markEdited($playlistId);
			$this->transactions->commit();
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}
	}

	/**
	 * @return array{playlist_metrics: array<string,int>, delete_id: int}
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws NotFoundException
	 * @throws UserException
	 */
	public function delete(int $playlistId, int $itemId): array
	{
		$this->transactions->begin();
		try
		{
			$playlistData = $this->checkPlaylistAcl($playlistId);
			$item         = $this->itemsRepository->findFirstBy(['item_id' => $itemId]);
			// the item id comes from the client: it must belong to the playlist the ACL was checked for
			if (empty($item) || (int) $item['playlist_id'] !== $playlistId)
				throw new NotFoundException('playlists', 'item_not_found', ['item_id' => $itemId]);

			$this->assertNotLocked($itemId, (int) $item['flags'], $playlistData);

			$deleteId = $this->itemsRepository->delete($itemId);
			if ($deleteId === 0)
				throw new TranslatableModuleException('playlists', 'item_not_deleted', ['item_id' => $itemId]);

			$this->itemsRepository->updatePositionsWhenDeleted($playlistId, $item['item_order']);
			$this->playlistsService->markEdited($playlistId);

			$playlistMetrics = $this->playlistMetricsCalculator->calculateFromPlaylistData($playlistData)->toFrontendArray();

			$this->transactions->commit();

			return ['playlist_metrics' => $playlistMetrics, 'delete_id' => $deleteId];
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}
	}

	/**
	 * @return array<string,mixed>
	 * @throws Exception
	 * @throws NotFoundException
	 */
	private function findItem(int $itemId): array
	{
		/** @var array<string,mixed> $item */
		$item = $this->itemsRepository->findFirstById($itemId);
		if ($item === [])
			throw new NotFoundException('playlists', 'item_not_found', ['item_id' => $itemId]);

		return $item;
	}

	/**
	 * An item which an admin locked can only be moved by the others.
	 *
	 * @param array<string,mixed> $playlist
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws UserException
	 */
	private function assertNotLocked(int $itemId, int $flags, array $playlist): void
	{
		if (ItemFlags::locked->isIn($flags) && !$this->playlistsService->isAdmin($playlist))
			throw new AccessDeniedException('playlists', 'item_is_locked', ['item_id' => $itemId]);
	}

	/**
	 * @return array<string,mixed>
	 * @throws ModuleException
	 */
	private function checkPlaylistAcl(int $playlistId): array
	{
		return $this->playlistsService->loadPlaylistForEdit($playlistId); // also checks rights
	}
}