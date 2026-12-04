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

use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Security\Crypt;
use App\Modules\Mediapool\Utils\MediaHandlerFactory;
use Defuse\Crypto\Crypto;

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

	/**
	 * An empty credential keeps the stored one, but only as long as the URL stays the same.
	 *
	 * @param array{url: string, use_auth: bool, username: string, password: string} $stream
	 */
	public function editMetadata(string $json, array $stream): string
	{
		$metadata = json_decode($json, true);
		if (!$stream['use_auth'] || $metadata['stream_url'] !== $stream['url'])
			unset($metadata['stream_username'], $metadata['stream_password']);

		$metadata['stream_url'] = $stream['url'];
		if ($stream['use_auth'])
		{
			foreach (['username', 'password'] as $field)
			{
				if ($stream[$field] !== '')
					$metadata['stream_' . $field] = Crypto::encrypt($stream[$field], $this->crypt->getEncryptionKey());
				elseif (!isset($metadata['stream_' . $field]))
					throw new TranslatableModuleException('mediapool', 'upload_stream_auth_' . $field . '_missing');
			}
		}

		return json_encode($metadata, JSON_THROW_ON_ERROR);
	}

	/**
	 * The URL for the player, which connects to the stream itself: it contains the credentials.
	 *
	 * @param array<string,mixed> $metadata
	 */
	public function buildPlayerUrl(array $metadata): string
	{
		if (!isset($metadata['stream_password']))
			return $metadata['stream_url'];

		$key             = $this->crypt->getEncryptionKey();
		$username        = rawurlencode(Crypto::decrypt($metadata['stream_username'], $key));
		$password        = rawurlencode(Crypto::decrypt($metadata['stream_password'], $key));
		[$scheme, $rest] = explode('://', $metadata['stream_url'], 2);

		return $scheme . '://' . $username . ':' . $password . '@' . $rest;
	}
}
