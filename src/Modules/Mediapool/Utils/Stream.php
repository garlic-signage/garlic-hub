<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2024 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

namespace App\Modules\Mediapool\Utils;


use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemException;

/**
 * This class handles stream media operations.
 * It extends the AbstractMediaHandler class to integrate with the
 * existing media handling framework.
 */
class Stream extends AbstractMediaHandler
{
	/**
	 * @throws CoreException
	 */
	public function __construct(Config $config, Filesystem $fileSystem)
	{
		parent::__construct($config, $fileSystem);
	}

	public function getMaxFileSize(): int
	{
		return 0;
	}

	/**
	 * @throws ModuleException
	 */
	public function checkFileBeforeUpload(int $size): void
	{}

	/**
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws FilesystemException
	 * @throws FrameworkException
	 */
	public function validateStoredFile(string $filePath): void
	{		
	}

	public function createThumbnail(string $filePath): void
	{
	/*	
	$vidcapPath = $this->ffmpeg->createVideoThumbnail('/'.$this->originalPath);

		$fileInfo = pathinfo($filePath);
		$thumbPath = '/'.$this->thumbPath.'/'.$fileInfo['filename'].'.jpg';
		$this->filesystem->move($vidcapPath, $thumbPath);

		$absolutePath = $this->getAbsolutePath($thumbPath);
		$this->imagick->readImage($absolutePath);
		$this->imagick->thumbnailImage($this->thumbWidth, $this->thumbHeight, true);
		$this->imagick->writeImage($absolutePath);
		*/
	}
}