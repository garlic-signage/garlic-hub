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

namespace App\Modules\Player\IndexCreation;

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\ModuleException;
use App\Modules\Player\Entities\PlayerEntity;
use League\Flysystem\FilesystemException;

/**
 * Handles the generation and management of SMIL index files based on different scenarios
 * such as forbidden, new, unreleased, released, testing, and scenarios related to corrupt content.
 */
class IndexProvider
{
	private readonly Config $config;
	private readonly IndexCreator $indexCreator;
	private string $filePath;

	public function __construct(Config $config, IndexCreator $indexCreator, private readonly PlaceholderIndex $placeholderIndex)
	{
		$this->config = $config;
		$this->indexCreator = $indexCreator;
	}

	/**
	 */
	public function handleForbidden(): void
	{
		$this->filePath = $this->config->getConfigValue('defaults', 'player', 'SmilDirectories').'/forbidden.smil';
	}


	/**
	 * @throws CoreException
	 */
	public function handleNew(PlayerEntity $playerEntity): void
	{
		// ToDo TransferHandler create transfer code and send SMIL with code or unreleased
		$this->filePath = $this->placeholder('unreleased', $playerEntity, 'unreleased.smil');
	}

	/**
	 * @throws CoreException
	 */
	public function handleUnreleased(PlayerEntity $playerEntity): void
	{
		// Todo check  for Transfer code and send smil with it or unreleased
		$this->filePath = $this->placeholder('unreleased', $playerEntity, 'unreleased.smil');

	}

	/**
	 * @throws ModuleException
	 * @throws FilesystemException
	 */
	public function handleReleased(PlayerEntity $playerEntity): void
	{
		if ($playerEntity->getPlaylistId() > 0)
		{
			$this->indexCreator->createForReleasedPlayer($playerEntity,	$this->config);
			$this->filePath = $this->indexCreator->getIndexFilePath();
		}
		else
		{
			$this->filePath = $this->placeholder('no_playlist', $playerEntity, 'released.smil');
		}

	}

	/**
	 */
	public function handleTestSMil(): void
	{
		$this->filePath = $this->config->getConfigValue('tests', 'player', 'SmilDirectories').'/index.smil';
	}

	/**
	 */
	public function handleCorrectSMil(): void
	{
		$this->filePath = $this->config->getConfigValue('simulations', 'player', 'SmilDirectories').'/without_errors.smil';
	}

	/**
	 */
	public function handleCorruptSMIL(): void
	{
		$this->filePath = $this->config->getConfigValue('simulations', 'player', 'SmilDirectories').'/broken_index.smil';
	}

	/**
	 */
	public function handleCorruptContent(): void
	{
		$this->filePath = $this->config->getConfigValue('simulations', 'player', 'SmilDirectories').'/unreachable_content.smil';
	}

	/**
	 */
	public function handleCorruptPrefetchContent(): void
	{
		$this->filePath = $this->config->getConfigValue('simulations', 'player', 'SmilDirectories').'/unreachable_prefetch_content.smil';
	}

	public function getFilePath(): string
	{
		// the index with the pictures of the branding page has its whole path
		return str_starts_with($this->filePath, '/') ? $this->filePath : $this->config->getPaths('systemDir').'/'.$this->filePath;
	}

	/**
	 * @param 'unreleased'|'no_playlist' $name
	 * @throws CoreException
	 */
	private function placeholder(string $name, PlayerEntity $playerEntity, string $defaultFile): string
	{
		$defaults = $this->config->getPaths('systemDir') . '/' . $this->config->getConfigValue('defaults', 'player', 'SmilDirectories');

		return $this->placeholderIndex->provide($name, $playerEntity, $defaults . '/' . $defaultFile);
	}
}