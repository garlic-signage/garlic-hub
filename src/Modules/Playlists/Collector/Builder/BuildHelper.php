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

namespace App\Modules\Playlists\Collector\Builder;

use App\Modules\Playlists\Collector\Contracts\ContentReaderInterface;
use App\Modules\Playlists\Collector\Contracts\ExternalContentReaderInterface;
use Psr\Log\LoggerInterface;
use App\Modules\Playlists\Helper\FillDefault;
use Throwable;

/**
 * The BuildHelper class is designed to collect and manipulate playlist content, including items, prefetches,
 * and exclusive content. It interacts with internal and external content sources and utilizes a logger for error handling.
 */
class BuildHelper
{
	private ContentReaderInterface $contentReader;
	private ExternalContentReaderInterface $externalContentReader;
	private LoggerInterface $logger;

	public function __construct(ContentReaderInterface $contentReader, ExternalContentReaderInterface $externalContentReader, LoggerInterface $logger
	)
	{
		$this->contentReader = $contentReader;
		$this->externalContentReader = $externalContentReader;
		$this->logger = $logger;
	}

	/**
	 * @param array<int,array<int,true>> $parents only for the nested calls, see removeRecursions()
	 */
	public function collectItems(int $playlistId, array $parents = []): string
	{
		try
		{
			$items      = $this->removeRecursions($this->contentReader->init($playlistId)->loadPlaylistItems(), $playlistId, $parents);
			$countMatch = preg_match_all('/{ITEMS_.*?}/', $items, $placeholders);
			if ($countMatch > 0)
			{
				foreach ($placeholders[0] as $value)
				{
					$subPlaylistId = $this->parsePlaylistPlaceholder($value);

					if (is_int($subPlaylistId) && $subPlaylistId > 0)
					{
						$items   = $this->addFillDefault($items, $subPlaylistId);
						$recurse = $this->collectItems((int) $subPlaylistId, $parents);
						if (!empty($recurse))
							$items = str_replace('{ITEMS_'.$subPlaylistId.'}', "\n".$recurse."\n", $items);
						else
							$items = str_replace('{ITEMS_'.$subPlaylistId.'}', '', $items);
					}
					else
					{
						// get Playlist url from value after #
						// @infection-ignore-all an id (0 or below) instead of a url fails in the reader anyway
						$url          = (string) $subPlaylistId;
						$externalData = $this->externalContentReader->init($url)->loadPlaylistItems();
						$items        = str_replace('{ITEMS_0#'.$url.'}', $externalData, $items);
					}
				}
			}
		}
		catch (Throwable $e)
		{
			$this->logger->error('Error recurse items: ' . $e->getMessage());
			$items = '';
		}
		return $items;
	}

	/**
	 * @param array<int,array<int,true>> $parents only for the nested calls, see removeRecursions()
	 */
	public function collectPrefetches(int $playlistId, array $parents = []): string
	{
		try
		{
			$prefetches = $this->removeRecursions($this->contentReader->init($playlistId)->loadPlaylistPrefetch(), $playlistId, $parents);
			$countMatch = preg_match_all('/{PREFETCH_.*?}/', $prefetches, $placeholders); // check if there are any nested container with change greediness when more than one PREFETCH in one line happens
			if ($countMatch > 0)
			{
				foreach ($placeholders[0] as $placeholder)
				{
					$subPlaylistId = $this->parsePlaylistPlaceholder($placeholder);
					$recurse = $this->collectPrefetches((int) $subPlaylistId, $parents);
					$prefetches = str_replace('{PREFETCH_' . $subPlaylistId . '}', $recurse, $prefetches);
				}
			}
		}
		catch (Throwable $e)
		{
			$this->logger->error('Error recurse prefetches: ' . $e->getMessage());
			$prefetches = '';
		}
		return $prefetches;
	}

	/**
	 * @param array<int,array<int,true>> $parents only for the nested calls, see removeRecursions()
	 */
	public function collectExclusives(int $playlistId, string $exclusive = '', array $parents = []): string
	{
		try
		{
			$exclusive .= $this->removeRecursions($this->contentReader->init($playlistId)->loadPlaylistExclusive(), $playlistId, $parents);
			$countMatch = preg_match_all('/{ITEMS_.*}/', $exclusive, $placeholders);
			if ($countMatch > 0)
			{
				foreach ($placeholders[0] as $placeholder)
				{
					$subPlaylistId = $this->parsePlaylistPlaceholder($placeholder);
					$exclusive     = $this->addFillDefault($exclusive, (int) $subPlaylistId);
					$subItems      = $this->removeRecursions($this->contentReader->init((int) $subPlaylistId)->loadPlaylistItems(), (int) $subPlaylistId, $parents);
					$exclusive     = str_replace('{ITEMS_' . $subPlaylistId . '}', $subItems, $exclusive);
					$exclusive     = $this->collectExclusives((int) $subPlaylistId, $exclusive, $parents); // check if there is something nested
				}
			}
		}
		catch (Throwable $e)
		{
			$this->logger->error('Error recurse exclusive: ' . $e->getMessage());
			$exclusive = '';
		}

		return $exclusive;
	}

	public function findFillDefault(int $playlistId): FillDefault
	{
		try
		{
			return $this->contentReader->init($playlistId)->loadFillDefault();
		}
		catch (Throwable $e)
		{
			$this->logger->error('Error reading fill default: ' . $e->getMessage());
			return FillDefault::INHERIT;
		}
	}

	/**
	 * The sequence around the placeholder is written by the export of the outer playlist, but the value belongs to the
	 * nested one: so it is up to date without a new export of the outer playlist.
	 */
	private function addFillDefault(string $content, int $subPlaylistId): string
	{
		$attribute = $this->findFillDefault($subPlaylistId)->toAttribute();
		if ($attribute === '')
			return $content;

		return (string) preg_replace('/ ?>(\s*\{ITEMS_' . $subPlaylistId . '\})/', $attribute . '>$1', $content);
	}

	/**
	 * The exported files can contain each other, although the database does not allow it: a file is older than the
	 * playlist when a nested playlist was removed without a new export. A placeholder which leads back to the
	 * playlist itself or to one it is nested in is removed, otherwise the collecting would never end.
	 *
	 * @param array<int,array<int,true>> $parents the playlists around every nested playlist, completed with the ones of this content
	 */
	private function removeRecursions(string $content, int $playlistId, array &$parents): string
	{
		$around = ($parents[$playlistId] ?? []) + [$playlistId => true];

		return (string) preg_replace_callback('/{(?:ITEMS|PREFETCH)_(\d+)}/', function (array $match) use ($playlistId, $around, &$parents): string
		{
			$subPlaylistId = (int) $match[1];
			if (isset($around[$subPlaylistId]))
			{
				$this->logger->error('Recursion: playlist ' . $playlistId . ' contains playlist ' . $subPlaylistId . ', which it is nested in. It is left out.');
				return '';
			}
			$parents[$subPlaylistId] = ($parents[$subPlaylistId] ?? []) + $around;

			return $match[0];
		}, $content);
	}

	private function parsePlaylistPlaceholder(string $placeholder): string|int
	{
		if (str_contains($placeholder, '#'))
		{
			// External URL
			$parts = explode('#', $placeholder);
			return substr($parts[1], 0, -1);
		}

		// Internal ID
		return (int)explode('_', $placeholder)[1];
	}

}