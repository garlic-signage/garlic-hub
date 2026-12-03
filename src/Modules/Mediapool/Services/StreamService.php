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

namespace App\Modules\Mediapool\Services;

use App\Framework\Security\Crypt;
use App\Modules\Mediapool\Utils\MediaHandlerFactory;

readonly class StreamService
{
	public const string MIMETYPE = 'video/x-stream';

	public function __construct(private MediaHandlerFactory $mediaHandlerFactory, private Crypt $crypt)
	{
	}

	/**
	 * The URL and credentials of a stream can be edited, so a clone needs its own checksum.
	 *
	 * @param array<string,mixed> $dataSet
	 * @return array<string,mixed>
	 */
	public function prepareClone(array $dataSet): array
	{
		$checksum     = $this->crypt->generateRandomString(32);
		$mediaHandler = $this->mediaHandlerFactory->createMediaHandler(self::MIMETYPE);
		$mediaHandler->createThumbnail($checksum);

		$dataSet['checksum']        = $checksum;
		$dataSet['thumb_extension'] = $mediaHandler->getThumbExtension();

		return $dataSet;
	}
}