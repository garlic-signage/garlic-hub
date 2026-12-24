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
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\UserException;
use App\Framework\Media\InstallationPackage;
use App\Shared\Firmware\FirmwareProvider;
use Doctrine\DBAL\Exception;

/**
 * The media which can be installed on a player. A ZIP archive may be one, too, e.g. for IAdea and QBiC.
 */
class FirmwareService implements FirmwareProvider
{
	public function __construct(private readonly MediaService $mediaService, private readonly Config $config)
	{}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	public function listFirmware(): array
	{
		return array_map(static fn(array $media): array => [
			'media_id'    => (string) $media['media_id'],
			'filename'    => (string) $media['filename'],
			'upload_time' => (string) $media['upload_time']
		], $this->findReadable());
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	public function findFirmware(string $mediaId): ?array
	{
		$media = array_find($this->findReadable(), static fn(array $media): bool => $media['media_id'] === $mediaId);
		if ($media === null)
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

	/**
	 * @return list<array<string,mixed>>
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	private function findReadable(): array
	{
		return $this->mediaService->listReadableByExtensions([...array_keys(InstallationPackage::MIME_TYPES), 'zip']);
	}
}
