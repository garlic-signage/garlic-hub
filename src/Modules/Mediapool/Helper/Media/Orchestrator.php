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

namespace App\Modules\Mediapool\Helper\Media;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\DatabaseException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\UserException;
use App\Framework\Controller\ReadsInput;
use App\Framework\Media\StreamProtocol;
use App\Modules\Mediapool\Services\FirmwareService;
use App\Modules\Mediapool\Services\MediaService;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;

/**
 * Validates the input for the mediapool media endpoints and executes the
 * requested action. Every validate method returns a response on error
 * and null when the input is valid.
 */
class Orchestrator
{
	use ReadsInput;

	private const array FILTER_MAP = [
		'images'    => ['image'],
		'videos'    => ['video'],
		'audios'    => ['audio'],
		'documents' => ['application/pdf'],
		'playable'  => MediaService::PLAYABLE_MIME_TYPES,
		'firmware'  => FirmwareService::MIME_TYPES,
	];

	public const int MIN_SEARCH_LENGTH = 2;

	private int $nodeId = 0;

	public function __construct(
		private readonly ResponseBuilder $responseBuilder,
		private readonly MediaService $mediaService
	) {}

	public function validateList(ResponseInterface $response): ?ResponseInterface
	{
		$this->nodeId = $this->id('node_id');
		if ($this->nodeId === 0)
			return $this->responseBuilder->missingNode($response);

		return null;
	}

	/**
	 * @throws Exception
	 * @throws UserException
	 */
	public function list(ResponseInterface $response): ResponseInterface
	{
		$mimeTypes = self::FILTER_MAP[$this->text('filter')] ?? [];
		$mediaList = $this->mediaService->listMedia($this->nodeId, $mimeTypes);

		return $this->responseBuilder->generalSuccess($response, ['media_list' => $mediaList]);
	}

	public function validateSearch(ResponseInterface $response): ?ResponseInterface
	{
		if (mb_strlen(trim($this->text('term'))) < self::MIN_SEARCH_LENGTH)
			return $this->responseBuilder->missingSearchTerm($response);

		return null;
	}

	/**
	 * @throws Exception
	 * @throws UserException
	 */
	public function search(ResponseInterface $response): ResponseInterface
	{
		$mimeTypes = self::FILTER_MAP[$this->text('filter')] ?? [];
		$mediaList = $this->mediaService->searchMedia(trim($this->text('term')), $mimeTypes);

		return $this->responseBuilder->generalSuccess($response, ['media_list' => $mediaList]);
	}

	public function validateGetInfo(ResponseInterface $response): ?ResponseInterface
	{
		if ($this->text('media_id') === '')
			return $this->responseBuilder->missingMediaId($response);

		return null;
	}

	/**
	 * @throws DatabaseException
	 * @throws UserException
	 */
	public function getInfo(ResponseInterface $response): ResponseInterface
	{
		$media = $this->mediaService->fetchMedia($this->text('media_id'));

		return $this->responseBuilder->generalSuccess($response, ['media' => $media]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateEdit(ResponseInterface $response): ?ResponseInterface
	{
		if ($this->text('media_id') === '')
			return $this->responseBuilder->missingMediaId($response);

		if (!is_string($this->input['filename'] ?? null))
			return $this->responseBuilder->missingFilename($response);

		if (!is_string($this->input['description'] ?? null))
			return $this->responseBuilder->missingDescription($response);

		// only the edit of a stream sends an URL
		if (array_key_exists('stream_url', $this->input))
			return $this->validateStreamUrl($response);

		return null;
	}

	/**
	 * @throws DatabaseException
	 * @throws UserException
	 */
	public function edit(ResponseInterface $response): ResponseInterface
	{
		$this->mediaService->updateMedia($this->text('media_id'), $this->text('filename'), $this->text('description'), $this->tags(), $this->stream());

		return $this->responseBuilder->generalSuccess($response, []);
	}

	/**
	 * @return list<string>|null null without a list: the tags stay as they are
	 */
	private function tags(): ?array
	{
		$tags = $this->input['tags'] ?? null;
		if (!is_array($tags))
			return null;

		// @infection-ignore-all MediaService::encodeTags walks the tags with foreach, their keys do not matter
		return array_values(array_filter($tags, is_string(...)));
	}

	/**
	 * For delete and clone, which need only the media id.
	 *
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateWithMediaId(ResponseInterface $response): ?ResponseInterface
	{
		if ($this->text('media_id') === '')
			return $this->responseBuilder->missingMediaId($response);

		return null;
	}

	/**
	 * @throws Exception
	 * @throws UserException
	 */
	public function delete(ResponseInterface $response): ResponseInterface
	{
		$count = $this->mediaService->deleteMedia($this->text('media_id'));

		return $this->responseBuilder->generalSuccess($response, ['data' => ['deleted_media' => $count]]);
	}

	/**
	 * @throws Exception
	 * @throws UserException
	 */
	public function clone(ResponseInterface $response): ResponseInterface
	{
		$newMedia = $this->mediaService->cloneMedia($this->text('media_id'));

		return $this->responseBuilder->generalSuccess($response, ['new_media' => $newMedia]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function validateMove(ResponseInterface $response): ?ResponseInterface
	{
		if ($this->text('media_id') === '' || !$this->hasId('node_id'))
			return $this->responseBuilder->missingMediaIdOrNode($response);

		return null;
	}

	/**
	 * @throws Exception
	 * @throws UserException
	 */
	public function move(ResponseInterface $response): ResponseInterface
	{
		$count = $this->mediaService->moveMedia($this->text('media_id'), $this->id('node_id'));

		return $this->responseBuilder->generalSuccess($response, ['data' => ['deleted_media' => $count]]);
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function validateStreamUrl(ResponseInterface $response): ?ResponseInterface
	{
		$url = trim($this->text('stream_url'));
		if ($url === '')
			return $this->responseBuilder->missingStreamUrl($response);

		try
		{
			return StreamProtocol::isValidStreamUrl($url) ? null : $this->responseBuilder->invalidStreamUrl($response);
		}
		catch (\InvalidArgumentException)
		{
			return $this->responseBuilder->invalidStreamUrl($response);
		}
	}

	/**
	 * @return array{url: string, use_auth: bool, username: string, password: string}|null null when no stream is edited
	 */
	private function stream(): ?array
	{
		if (!array_key_exists('stream_url', $this->input))
			return null;

		return [
			'url'      => trim($this->text('stream_url')),
			'use_auth' => $this->text('stream_use_auth') !== '',
			'username' => trim($this->text('stream_auth_username')),
			'password' => $this->text('stream_auth_password')
		];
	}
}