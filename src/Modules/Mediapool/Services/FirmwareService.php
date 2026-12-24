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

namespace App\Modules\Mediapool\Services;

use App\Framework\Config\Config;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\UserException;
use App\Framework\Media\InstallationPackage;
use App\Shared\Firmware\FirmwareProvider;
use Doctrine\DBAL\Exception;

/**
 * The media which can be installed on a player. A ZIP archive may be one, too, e.g. for IAdea and QBiC.
 */
class FirmwareService implements FirmwareProvider
{
	/** also the filter "firmware" of the media list */
	public const array MIME_TYPES = [
		InstallationPackage::MIME_TYPES['apk'],
		InstallationPackage::MIME_TYPES['pkg'],
		InstallationPackage::MIME_TYPES['exe'],
		InstallationPackage::MIME_TYPES['dmg'],
		InstallationPackage::MIME_TYPES['xz'],
		'application/zip'
	];

	public function __construct(private readonly MediaService $mediaService, private readonly Config $config)
	{}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	public function findFirmware(string $mediaId): ?array
	{
		try
		{
			$media = $this->mediaService->fetchMedia($mediaId);
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return null;
		}

		if (!in_array($media['mimetype'], self::MIME_TYPES, true))
			return null;

		$path = $this->config->getPaths('systemDir') . '/' . $this->mediaService->getPathOriginals() . '/' . $media['checksum'] . '.' . $media['extension'];
		if (!is_file($path))
			return null;

		return [
			'media_id'  => $mediaId,
			'filename'  => (string) $media['filename'],
			'checksum'  => (string) $media['checksum'],
			'extension' => (string) $media['extension'],
			'size'      => (int) filesize($path),
			'md5'       => (string) md5_file($path) // the only method the players know
		];
	}
}
