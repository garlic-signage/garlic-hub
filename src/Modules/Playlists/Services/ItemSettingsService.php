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

use App\Framework\Config\Config;
use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\UserException;
use App\Framework\Helper\Serialization;
use App\Modules\Playlists\Helper\ItemFlags;
use App\Modules\Playlists\Helper\ItemType;
use App\Modules\Playlists\Helper\Transition;
use Doctrine\DBAL\Exception;
use Throwable;

/**
 * The settings of an item: its flags for images and videos scaling and alignment, and the transition for all which is visible.
 */
readonly class ItemSettingsService
{
	public function __construct(
		private ItemsService $itemsService,
		private PlaylistsService $playlistsService,
		private PlaylistMetricsCalculator $playlistMetricsCalculator,
		private Transactions $transactions,
		private Config $config
	) {}

	/**
	 * @return array{item_id:int, item_name:string, disabled:bool, locked:bool, loggable:bool, fit:string, media_align:string, transition:Transition, can_lock:bool, can_log:bool, can_scale:bool, can_transition:bool}
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 * @throws ModuleException
	 * @throws UserException
	 */
	public function fetchSettings(int $itemId): array
	{
		$item       = $this->itemsService->fetchItemById($itemId); // checks rights, too
		$playlist   = $this->playlistsService->loadPureById((int) $item['playlist_id']);
		$properties = Serialization::unserializeSecure($item['properties']);
		$flags      = (int) $item['flags'];

		return [
			'item_id'     => $itemId,
			'item_name'   => (string) $item['item_name'],
			'disabled'    => ItemFlags::disabled->isIn($flags),
			'locked'      => ItemFlags::locked->isIn($flags),
			'loggable'    => ItemFlags::loggable->isIn($flags),
			'fit'         => $this->property($properties, 'fit'),
			'media_align' => $this->property($properties, 'media_align'),
			'transition'  => Transition::fromProperties($properties),
			'can_lock'    => $this->playlistsService->isAdmin($playlist),
			'can_log'     => $item['item_type'] !== ItemType::PLAYLIST->value,
			'can_scale'   => $this->isScalable((string) $item['mimetype']),
			'can_transition' => $item['item_type'] !== ItemType::PLAYLIST->value && !str_starts_with((string) $item['mimetype'], 'audio/')
		];
	}

	/**
	 * A setting which the item or the user may not have is left out.
	 *
	 * @param array{disabled?:bool, locked?:bool, loggable?:bool, fit?:string, media_align?:string, transition?:Transition} $settings
	 * @return array{flags:int, properties:string, playlist_metrics:array<string,int>}
	 * @throws Throwable
	 */
	public function saveSettings(int $itemId, array $settings): array
	{
		$this->transactions->begin();
		try
		{
			$current  = $this->fetchSettings($itemId);
			$item     = $this->itemsService->fetchItemById($itemId);
			$playlist = $this->playlistsService->loadPureById((int) $item['playlist_id']);

			$flags = ItemFlags::disabled->set((int) $item['flags'], $settings['disabled'] ?? $current['disabled']);
			if ($current['can_lock'])
				$flags = ItemFlags::locked->set($flags, $settings['locked'] ?? $current['locked']);
			if ($current['can_log'])
				$flags = ItemFlags::loggable->set($flags, $settings['loggable'] ?? $current['loggable']);

			$properties = Serialization::unserializeSecure($item['properties']);
			if ($current['can_scale'])
			{
				foreach (['fit', 'media_align'] as $key)
				{
					// an unchanged default is not stored: the item follows the default of the settings
					if (isset($settings[$key]) && $settings[$key] !== $current[$key])
						$properties[$key] = $settings[$key];
				}
			}
			if ($current['can_transition'] && isset($settings['transition']))
				$properties = $settings['transition']->toProperties() + array_diff_key($properties, ['transition' => true, 'transition_duration' => true]);

			$saveData = ['flags' => $flags, 'properties' => $properties === [] ? '' : serialize($properties)];

			$this->itemsService->update($itemId, $saveData); // refuses a locked item
			// an enabled item counts again: this may exceed the time limit
			$metrics = $this->playlistMetricsCalculator->calculateFromPlaylistData($playlist)->toFrontendArray();
			$this->transactions->commit();

			return $saveData + ['playlist_metrics' => $metrics];
		}
		catch (Throwable $e)
		{
			$this->transactions->rollBack();
			throw $e;
		}
	}

	private function isScalable(string $mimetype): bool
	{
		return str_starts_with($mimetype, 'image/') || str_starts_with($mimetype, 'video/');
	}

	/**
	 * @param array<string,mixed> $properties
	 * @throws CoreException
	 */
	private function property(array $properties, string $key): string
	{
		return (string) ($properties[$key] ?? $this->config->getConfigValue($key, 'playlists', 'Defaults'));
	}
}
