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
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A copy of the index which a player fetched last, for its device management. The delivered file itself does not tell it:
 * there is one per playlist, the preview writes it, too, and a player without a playlist gets a file which all have.
 */
readonly class FetchedIndex
{
	private const string FILE_NAME = 'fetched.smil';

	public function __construct(private Filesystem $fileSystem, private IndexFile $indexFile, private Config $config, private LoggerInterface $logger)
	{}

	/**
	 * Written only when it changed. The player gets its index, also when the copy fails.
	 */
	public function store(string $uuid, string $deliveredFile): void
	{
		try
		{
			$this->indexFile->setIndexFilePath($this->path($uuid))->handleIndexFile((string) file_get_contents($deliveredFile));
		}
		catch (Throwable $e)
		{
			$this->logger->error('Copy of the fetched index failed: ' . $e->getMessage());
		}
	}

	/**
	 * @return string empty when the player fetched nothing yet
	 * @throws CoreException
	 * @throws FilesystemException
	 */
	public function read(string $uuid): string
	{
		$path = $this->path($uuid);

		return $this->fileSystem->fileExists($path) ? $this->fileSystem->read($path) : '';
	}

	/**
	 * @throws CoreException
	 */
	private function path(string $uuid): string
	{
		return $this->config->getConfigValue('path_smil_index', 'player') . '/' . $uuid . '/' . self::FILE_NAME;
	}
}
