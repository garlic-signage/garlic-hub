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

namespace App\Modules\Playlists\Services\InsertItems;

use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Exceptions\UserException;
use App\Modules\Auth\UserSession;
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\Mediapool\Services\StreamService;
use App\Modules\Playlists\Helper\ItemDatasource;
use App\Modules\Playlists\Helper\ItemType;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Services\PlaylistMetricsCalculator;
use App\Modules\Playlists\Services\PlaylistsService;
use App\Modules\Playlists\Services\WidgetsService;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;
use Throwable;

class Media extends AbstractInsertItem
{
	private MediaService $mediaService;
	private WidgetsService $widgetsService;

	public function __construct(
		ItemsRepository $itemsRepository,
		Transactions $transactions,
		MediaService $mediaService,
		PlaylistsService $playlistsService,
		PlaylistMetricsCalculator $playlistMetricsCalculator,
		WidgetsService $widgetsService,
		UserSession $userSession,
		LoggerInterface $logger)
	{
		$this->itemsRepository  = $itemsRepository;
		$this->transactions     = $transactions;
		$this->playlistsService = $playlistsService;
		$this->mediaService     = $mediaService;
		$this->widgetsService   = $widgetsService;
		$this->playlistMetricsCalculator = $playlistMetricsCalculator;
		$this->userSession      = $userSession;

		// @infection-ignore-all the parent only keeps the logger
		parent::__construct($logger);
	}

	/**
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function insert(int $playlistId, int|string $insertId, int $position): array
	{
		$this->transactions->begin();
		try
		{
			$playlistData = $this->checkPlaylistAcl($playlistId);

			$media = $this->mediaService->fetchMedia((string) $insertId); // checks rights, too
			if (!MediaService::isPlayable((string) $media['mimetype']))
				throw new TranslatableModuleException('playlists', 'media_not_playable', ['media_id' => $insertId]);

			/*			if (!$this->allowedByTimeLimit($playlistId, $playlistData['time_limit']))
							throw new ModuleException('items', 'Playlist time limit exceeds');
			*/
			$itemDuration =  $this->playlistMetricsCalculator->calculateRemainingMediaDuration($playlistData, $media);
			$this->itemsRepository->updatePositionsWhenInserted($playlistId, $position);

			$saveItem = [
				'playlist_id'   => $playlistId,
				'datasource'    => ($media['mimetype'] === StreamService::MIMETYPE ? ItemDatasource::STREAM : ItemDatasource::FILE)->value,
				'UID'           => $this->userSession->getUID(),
				'item_duration' => $itemDuration,
				'item_filesize' => $media['metadata']['size'],
				'item_order'    => $position,
				'item_name'     => $media['filename'],
				'item_type'     => ItemType::MEDIAPOOL->value,
				'file_resource' => $media['checksum'],
				'mimetype'      => $media['mimetype'],
			];
			if ($media['mimetype'] === 'application/widget' && !empty($media['config_data']))
				$saveItem['content_data'] = $this->widgetsService->prepareContentData($media['config_data'], [], true);
			else
				$saveItem['content_data'] = '';

			$insertId = $this->itemsRepository->insert($saveItem);
			if ($insertId === 0)
				throw new TranslatableModuleException('playlists', 'item_not_inserted', ['playlist_id' => $playlistId]);

			$this->playlistsService->markEdited($playlistId);

			$saveItem['item_id'] = $insertId;
			$saveItem['paths'] = $media['paths'];
			$saveItem['urls']  = $media['urls'];

			$playlistMetrics = $this->playlistMetricsCalculator->calculateFromPlaylistData($playlistData)->toFrontendArray();

			$this->transactions->commit();

			return ['playlist_metrics' => $playlistMetrics, 'item' => $saveItem];
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}
	}

}