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

namespace App\Modules\Player\IndexCreation;

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Entities\PlayerEntity;
use App\Shared\Branding\BrandingFiles;
use App\Shared\Branding\BrandingStore;
use App\Shared\Branding\PlaceholderImage;
use ImagickException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The index of a player which has nothing to play, with the pictures of the branding page: the default index with
 * another picture. The files are created with the first request and removed when the branding is saved.
 */
readonly class PlaceholderIndex
{
	public function __construct(
		private Config $config,
		private BrandingStore $store,
		private BrandingFiles $files,
		private PlaceholderImage $image,
		private LoggerInterface $logger
	) {}

	/**
	 * @param 'unreleased'|'no_playlist' $name
	 * @param string $defaultIndex the path of the index of garlic-hub
	 * @return string the path of the index, the default one while nothing is changed or when something fails
	 */
	public function provide(string $name, PlayerEntity $player, string $defaultIndex): string
	{
		$branding = $this->store->load();
		if ($branding === null || ($branding[$name] === '' && !$branding['show_player_id']))
			return $defaultIndex;

		try
		{
			// the web server delivers the files to everybody: the name with the player can not be guessed
			$base  = $name . '-' . $branding['revision'] . ($branding['show_player_id'] ? '-' . substr(hash('sha256', $player->getUuid()), 0, 32) : '');
			$index = $base . '.smil';
			$image = $branding['show_player_id'] ? $base . '.jpg' : $branding[$name];
			if ($this->files->exists($index) && $this->files->exists($image))
				return $this->files->path($index);

			return $this->create($index, $image, $branding, $name, $player, $defaultIndex);
		}
		catch (Throwable $e)
		{
			// the player has to show something
			$this->logger->error('Placeholder of the branding failed: ' . $e->getMessage());
			return $defaultIndex;
		}
	}

	/**
	 * @param 'unreleased'|'no_playlist' $name
	 * @param array{show_player_id:bool, text_position:string, text_align:string, text_color:string, unreleased:string, no_playlist:string, ...} $branding
	 * @throws CoreException
	 * @throws ImagickException
	 */
	private function create(string $index, string $image, array $branding, string $name, PlayerEntity $player, string $defaultIndex): string
	{
		$content = (string) file_get_contents($defaultIndex);
		if (preg_match('#src="(smil/defaults/media/[a-z]+\.jpg)"#', $content, $matches) !== 1)
			throw new CoreException('No picture in ' . $defaultIndex);

		if ($branding['show_player_id'])
		{
			$background = $branding[$name] !== '' ? $this->files->path($branding[$name]) : $this->config->getPaths('systemDir') . '/public/' . $matches[1];
			$this->files->write($image, $this->image->withText($background, 'ID: ' . $player->getPlayerId(), $branding['text_position'], $branding['text_align'], $branding['text_color']));
		}

		// relative like in the default index
		$this->files->write($index, str_replace($matches[1], ltrim($this->files->url($image), '/'), $content));

		return $this->files->path($index);
	}
}
