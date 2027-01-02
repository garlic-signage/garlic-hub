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

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Services\AbstractBaseService;
use App\Modules\Player\Entities\PlayerEntity;
use App\Modules\Player\Enums\PlayerStatus;
use App\Modules\Player\IndexCreation\FetchedIndex;
use App\Modules\Player\IndexCreation\IndexProvider;
use App\Modules\Player\IndexCreation\PlayerDataAssembler;
use App\Modules\Player\Reports\ConnectLog;
use Doctrine\DBAL\Exception;
use League\Flysystem\FilesystemException;
use Psr\Log\LoggerInterface;
use Throwable;
/*
1. parse User Agent
2. Fetch Player data from DB
3. select SMIL according to player status.
	if there is player status 3 (with License)
		1. check for commands => generate Task scheduler
		2. send correct SMIL

 	1. get the right SMIL depending on player model
 	2. Build SMIL
 	3. Write SMIL if it is different from previous stored
	4. send to player
*/
class PlayerIndexService extends AbstractBaseService
{
	private readonly PlayerDataAssembler $playerDataAssembler;
	private readonly IndexProvider $indexProvider;
	private PlayerEntity $playerEntity;

	public function __construct(PlayerDataAssembler $playerDataAssembler, IndexProvider $indexProvider, LoggerInterface $logger, private readonly ConnectLog $connectLog, private readonly FetchedIndex $fetchedIndex)
	{
		$this->playerDataAssembler = $playerDataAssembler;
		$this->indexProvider       = $indexProvider;
		parent::__construct($logger);
	}

	/**
	 * @param int $ownerId owner of a new player, the request comes from the player itself without a user session
	 * @param array<string,string> $server
	 */
	public function handleIndexRequest(int $ownerId, string $userAgent, array $server, bool $localPlayer): string
	{
		try
		{
			$this->logger->info('Connection from: ' . $userAgent);

			if ($this->playerDataAssembler->parseUserAgent($userAgent))
			{
				$this->playerDataAssembler->setServerData($server);
				$this->determinePlayerEntities($localPlayer);
				$this->connectLog->record($this->playerEntity->getUuid(), $this->playerEntity->getRefresh());
				$this->handlePlayerStats($ownerId);
				// with HEAD the player only asks whether there is a new one
				if (($server['REQUEST_METHOD'] ?? '') !== 'HEAD')
					$this->fetchedIndex->store($this->playerEntity->getUuid(), $this->indexProvider->getFilePath());
			}
			else
			{
				$this->indexProvider->handleForbidden();
			}

			return $this->indexProvider->getFilePath();
		}
		catch (Throwable $e)
		{
			// the request comes from a player device, not from the browser: it gets an empty index instead of a json error
			$this->logger->error('Error fetch Index: ' . $e->getMessage());
			// Todo send Email with exception reason to admin maybe send an prepared error smil to call operator
		}
		return '';
	}


	/**
	 * The preview of a player in the hub gets the index which the device gets, but without a trace in the
	 * database: no last access, so the player is not shown as online, and no registration of an unknown player.
	 * The access to the player is checked by the caller.
	 */
	public function handlePreviewRequest(int $playerId): string
	{
		try
		{
			$this->playerEntity = $this->playerDataAssembler->fetchStoredPlayer($playerId);
			if ($this->playerEntity->getStatus() === PlayerStatus::UNREGISTERED->value)
				return '';

			$this->handlePlayerStats(0);

			return $this->indexProvider->getFilePath();
		}
		catch (Throwable $e)
		{
			$this->logger->error('Error fetch preview index: ' . $e->getMessage());
		}
		return '';
	}

	/**
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 */
	private function handlePlayerStats(int $ownerId): void
	{
		switch ($this->playerEntity->getStatus())
		{
			case PlayerStatus::UNREGISTERED->value:
				$this->playerEntity = $this->playerDataAssembler->insertNewPlayer($ownerId);
				$this->indexProvider->handleNew($this->playerEntity);
				break;
			case PlayerStatus::UNRELEASED->value:
				$this->indexProvider->handleUnreleased($this->playerEntity);
				break;
			case PlayerStatus::RELEASED->value:
				$this->indexProvider->handleReleased($this->playerEntity);
				break;
			case PlayerStatus::DEBUG_FTP->value:
				$this->indexProvider->handleTestSMil();
				break;
			case PlayerStatus::TEST_SMIL_OK->value:
				$this->indexProvider->handleCorrectSMil();
				break;
			case PlayerStatus::TEST_SMIL_ERROR->value:
				$this->indexProvider->handleCorruptSMIL();
				break;
			case PlayerStatus::TEST_NO_CONTENT->value:
				$this->indexProvider->handleCorruptContent();
				break;
			case PlayerStatus::TEST_NO_PREFETCH->value:
				$this->indexProvider->handleCorruptPrefetchContent();
				break;
			default:
				throw new ModuleException('player_index', 'Unknown player status: ' . $this->playerEntity->getStatus());
		}
	}

	/**
	 * @throws ModuleException
	 * @throws Exception
	 */
	private function determinePlayerEntities(bool $localPlayer): void
	{
		if (!$localPlayer)
			$this->playerEntity = $this->playerDataAssembler->fetchDatabase();
		else
			$this->playerEntity = $this->playerDataAssembler->handleLocalPlayer();

	}
}