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

use App\Framework\Config\Config;
use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Media\MediaUrlSigner;
use App\Modules\Auth\UserSession;
use App\Modules\Playlists\Helper\ItemType;
use App\Modules\Playlists\Helper\TemplateItemName;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Services\PlaylistMetricsCalculator;
use App\Modules\Playlists\Services\PlaylistsService;
use App\Modules\Templates\Services\TemplatesService;
use Doctrine\DBAL\Exception;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use Psr\Log\LoggerInterface;
use Throwable;

class Template extends AbstractInsertItem
{
	public function __construct(ItemsRepository $itemsRepository,
								Transactions $transactions,
								private readonly TemplatesService $templatesService,
								private readonly Config $config,
								private readonly Filesystem $fileSystem,
								private readonly MediaUrlSigner $mediaUrlSigner,
								private readonly TemplateItemName $templateItemName,
								PlaylistsService $playlistsService,
								PlaylistMetricsCalculator $playlistMetricsCalculator,
								UserSession $userSession,
								LoggerInterface $logger)
	{
		$this->itemsRepository  = $itemsRepository;
		$this->transactions     = $transactions;
		$this->playlistsService = $playlistsService;
		$this->playlistMetricsCalculator = $playlistMetricsCalculator;
		$this->userSession      = $userSession;

		// @infection-ignore-all the parent only keeps the logger
		parent::__construct($logger);
	}

    /**
     * @return array<string,mixed>
     * @throws CoreException
     * @throws Exception
     * @throws FilesystemException
     * @throws FrameworkException
     * @throws ModuleException
     * @throws UserException
     */
	public function insert(int $playlistId, string|int $insertId, int $position): array
	{
		// the ACL check and the copied file paths must use the same number
		$insertId = (int) $insertId;
		$this->transactions->begin();
		try
		{

			$playlistData = $this->checkPlaylistAcl($playlistId);

			// a viewer of the template may use it
			$template = $this->templatesService->loadUsableById($insertId);

			/*			if (!$this->allowedByTimeLimit($playlistId, $playlistData['time_limit']))
							throw new ModuleException('items', 'Playlist time limit exceeds');
			*/

			$dur          = (int) $this->config->getConfigValue('duration', 'playlists', 'Defaults');

			$itemDuration =  $this->playlistMetricsCalculator->calculateRemainingDuration($playlistData, $dur);
			$this->itemsRepository->updatePositionsWhenInserted($playlistId, $position);


			$saveItem = [
				'playlist_id'   => $playlistId,
				'datasource'    => 'file',
				'UID'           => $this->userSession->getUID(),
				'item_duration' => $itemDuration,
				'item_filesize' => 0,
				'item_order'    => $position,
				'item_name'     => $template['name'],
				'item_type'     => ItemType::TEMPLATE->value,
				'file_resource' => $insertId,
				'content_data'  => $template['content'],
				'mimetype'      => 'image/jpeg'
			];
			$id = (int) $this->itemsRepository->insert($saveItem);
			if ($id === 0)
				throw new TranslatableModuleException('playlists', 'item_not_inserted', ['playlist_id' => $playlistId]);

			$this->playlistsService->markEdited($playlistId);

			$nameItem             = $this->templateItemName->build($id, (string) $template['content']);
			$fileNameTemplate     = $insertId.'.jpg';
			$fileNameItem         = $nameItem.'.jpg';
			$thumbPathTemplate    = $this->config->getConfigValue('thumbnails', 'templates', 'directories').'/'.$fileNameTemplate;
			$orginalPathTemplate  = $this->config->getConfigValue('originals', 'templates', 'directories').'/'.$fileNameTemplate;
			$thumbPathItem        = $this->config->getConfigValue('thumbnails', 'playlists', 'directories').'/'.$fileNameItem;
			$orginalPathItem      = $this->config->getConfigValue('originals', 'playlists', 'directories').'/'.$fileNameItem;;

			$this->fileSystem->copy($orginalPathTemplate, $orginalPathItem);
			$this->fileSystem->copy($thumbPathTemplate, $thumbPathItem);
			$saveItem['item_id'] = $id;
			$saveItem['paths']['thumbnail'] = $thumbPathItem;
			$saveItem['urls']['thumbnail']  = $this->mediaUrlSigner->itemThumbUrl($nameItem, 'jpg');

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