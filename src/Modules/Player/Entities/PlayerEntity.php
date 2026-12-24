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

namespace App\Modules\Player\Entities;

use App\Modules\Playlists\Collector\Contracts\PlaylistTargetInterface;
use App\Framework\Config\Config;
use App\Modules\Player\Enums\PlayerModel;
use App\Modules\Player\IndexCreation\UserAgentHandler;
use DateTime;

/**
 * Represents a player entity, encapsulating various properties related to a player's
 * configurations, status, and associated data.
 *
 * The class provides methods to retrieve these properties, which include player metadata,
 * playlist details, geographical location, configuration settings, administrative controls,
 * and more. These properties can be dynamically initialized during object construction
 * using the provided data array.
 *
 * This entity also interacts with associated components like the configuration handler
 * (`Config`) and user agent handler (`UserAgentHandler`) to build additional derived properties
 * such as model information and unique IDs.
 *
 * Key responsibilities include:
 * - Managing player-specific metadata like ID, name, status, and durations.
 * - Handling playlist-associated data, including playlist names, modes, and zones.
 * - Working with complex data structures like reports, commands, categories, and properties.
 * - Offering methods for accessing remote administration and screen time settings.
 * - Providing access to configuration and system URLs like API endpoints and report servers.
 */
class PlayerEntity implements PlaylistTargetInterface
{
	const int DEFAULT_PLAYER_REFRESH = 300;
	private const string DATE_FORMAT   = 'Y-m-d H:i:s';
	private const string DEFAULT_DATE  = '2025-01-01 00:00:00';
	private readonly Config $config;
	private string $indexUrl;
	private int $playerId;
	private int $playlistId;
	private int $UID;
	private DateTime $lastAccess;
	private DateTime $lastUpdate;
	private DateTime $lastUpdatePlaylist;
	private int $status;
	private int $refresh;
	private int $licenceId;
	private PlayerModel $model;
	private bool $isIntranet;
	private string $apiEndpoint;
	private string $uuid;
	/**
	 * @var array<string,mixed>
	 */
	private array $commands;
	/**
	 * @var array<string,mixed>
	 */
	private array $reports;
	private string $firmwareVersion;
	private string $playerName;
	private string $playlistName;
	private int $duration;
	/**
	 * @var array<string,mixed>
	 */
	private array $locationData;
	private string $locationLongitude;
	private string $locationLatitude;
	private string $playlistMode;
	/**
	 * @var array<string,mixed>
	 */
	private array $layout;
	/**
	 * @var array<string,mixed>
	 */
	private array $categories;
	/**
	 * @var array<string,mixed>
	 */
	private array $properties;
	/**
	 * @var array<string,mixed>
	 */
	private array $remoteAdministration;
	/**
	 * @var array<string,mixed>
	 */
	private array $screenTimes;

	/**
	 * @param array<string,mixed> $data
	 */
	public function __construct(Config $config, UserAgentHandler $userAgentHandler, array $data)
	{
		$this->config = $config;
		$this->indexUrl             = $data['index_url'] ?? '';
		$this->playerId             = $data['player_id'] ?? 1;
		$this->playlistId           = $data['playlist_id'] ?? 0;
		$this->UID                  = $data['UID'] ?? 1;

		$this->lastAccess           = $this->parseDate($data['last_access'] ?? null);
		$this->lastUpdate           = $this->parseDate($data['last_update'] ?? null);
		$this->lastUpdatePlaylist   = $this->parseDate($data['last_update_playlist'] ?? null);
		$this->duration             = $data['duration'] ?? 0;
		$this->status               = $data['status'] ?? 0;
		$this->refresh              = $data['refresh'] ?? self::DEFAULT_PLAYER_REFRESH;
		$this->licenceId            = $data['licence_id'] ?? 0;
		$this->model                = $userAgentHandler->getModel();
		$this->isIntranet           = $data['is_intranet'] ?? false;
		$this->apiEndpoint          = $data['api_endpoint'] ?? '';
		$this->uuid                 = $userAgentHandler->getUuid();
		$this->commands             = $data['commands'] ?? [];
		$this->reports              = $data['reports'] ?? [];
		$this->firmwareVersion      = $userAgentHandler->getFirmware();
		$this->playerName           = $userAgentHandler->getName();
		$this->playlistName         = $data['playlist_name'] ?? '';
		$this->playlistMode         = $data['playlist_mode'] ?? '';
		$this->layout                = $data['layout'] ?? [];
		$this->locationData         = $data['location_data'] ?? [];
		$this->locationLongitude    = $data['location_longitude'] ?? '';
		$this->locationLatitude     = $data['location_latitude'] ?? '';
		$this->categories           = $data['categories'] ?? [];
		$this->properties           = $data['properties'] ?? [];
		$this->remoteAdministration = $data['remote_administration'] ?? [];
		$this->screenTimes          = $data['screen_times'] ?? [];
	}

	/**
	 * A date which is missing or has not the format of the database counts as the default date: a date that
	 * can not be read must not leave the entity half built.
	 */
	private function parseDate(mixed $value): DateTime
	{
		$date = is_string($value) ? DateTime::createFromFormat(self::DATE_FORMAT, $value) : false;

		return $date !== false ? $date : new DateTime(self::DEFAULT_DATE);
	}

	public function getPlayerId(): int
	{
		return $this->playerId;
	}

	public function getPlaylistId(): int
	{
		return $this->playlistId;
	}

	public function getUID(): int
	{
		return $this->UID;
	}

	public function getLastAccess(): DateTime
	{
		return $this->lastAccess;
	}

	public function getLastUpdate(): DateTime
	{
		return $this->lastUpdate;
	}

	public function getStatus(): int
	{
		return $this->status;
	}

	public function getRefresh(): int
	{
		return $this->refresh;
	}

	public function getDuration(): int
	{
		return $this->duration;
	}

	public function getLicenceId(): int
	{
		return $this->licenceId;
	}

	public function getModel(): PlayerModel
	{
		return $this->model;
	}

	public function isIntranet(): bool
	{
		return $this->isIntranet;
	}

	public function getApiEndpoint(): string
	{
		return $this->apiEndpoint;
	}

	public function getUuid(): string
	{
		return $this->uuid;
	}

	public function getLastUpdatePlaylist(): DateTime
	{
		return $this->lastUpdatePlaylist;
	}

	public function getPlaylistName(): string
	{
		return $this->playlistName;
	}

	public function getPlaylistMode(): string
	{
		return $this->playlistMode;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getLayout(): array
	{
		return $this->layout;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getCommands(): array
	{
		return $this->commands;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getReports(): array
	{
		return $this->reports;
	}

	public function getFirmwareVersion(): string
	{
		return $this->firmwareVersion;
	}

	public function getPlayerName(): string
	{
		return $this->playerName;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getLocationData(): array
	{
		return $this->locationData;
	}

	public function getLocationLongitude(): string
	{
		return $this->locationLongitude;
	}

	public function getLocationLatitude(): string
	{
		return $this->locationLatitude;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getCategories(): array
	{
		return $this->categories;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getProperties(): array
	{
		return $this->properties;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getRemoteAdministration(): array
	{
		return $this->remoteAdministration;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function getScreenTimes(): array
	{
		return $this->screenTimes;
	}

	/**
	 * Where the player puts its play log, events and system reports: garlic-hub itself or an external server. Empty
	 * while the reports are off.
	 */
	public function getReportServer(): string
	{
		if (!$this->config->isSwitchOn('enabled', 'player', 'Reports'))
			return '';

		if ($this->config->getConfigValue('server', 'player', 'Reports') === 'external')
			return $this->config->getConfigValue('report_server_url', 'player', 'Reports');

		return $this->getHubReportServer();
	}

	/**
	 * Where the player puts its inventory and the executions of its commands: always garlic-hub, only it knows the media
	 * and the commands. Empty while the scheduler is off: nobody would take the files in.
	 */
	public function getHubReportServer(): string
	{
		if (!$this->config->isSwitchOn('enabled', 'player', 'Reports') || !$this->config->isSwitchOn('enabled', 'system', 'Scheduler'))
			return '';

		$host = preg_match('#^https?://[^/]+#i', $this->indexAddress(), $matches) === 1 ? $matches[0] : '';

		return $host === '' ? '' : $host . $this->config->getConfigValue('report_url', 'player');
	}

	/**
	 * The address below which the player finds its files, e.g. the task list.
	 */
	public function getIndexPath(): string
	{
		return $this->indexAddress() . '/' . $this->getUuid();
	}

	private function indexAddress(): string
	{
		return $this->config->getConfigValue('index_server_url', 'player') ?: $this->indexUrl;
	}
}