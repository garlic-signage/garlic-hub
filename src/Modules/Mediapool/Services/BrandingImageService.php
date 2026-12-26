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
use App\Shared\Branding\BrandingImageProvider;
use Doctrine\DBAL\Exception;

/**
 * The pictures of the mediapool which every browser shows.
 */
readonly class BrandingImageService implements BrandingImageProvider
{
	private const array EXTENSIONS = ['svg', 'png', 'jpg', 'jpeg', 'webp', 'gif'];

	public function __construct(private MediaService $mediaService, private Config $config)
	{}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws UserException
	 */
	public function findImage(string $mediaId): ?array
	{
		try
		{
			$media = $this->mediaService->fetchMedia($mediaId);
		}
		catch (NotFoundException|AccessDeniedException)
		{
			return null;
		}

		$extension = (string) $media['extension'];
		if (!str_starts_with((string) $media['mimetype'], 'image/') || !in_array($extension, self::EXTENSIONS, true))
			return null;

		$path = $this->config->getPaths('systemDir') . '/' . $this->mediaService->getPathOriginals() . '/' . $media['checksum'] . '.' . $extension;
		if (!is_file($path))
			return null;

		return ['path' => $path, 'extension' => $extension, 'size' => (int) filesize($path)];
	}
}
