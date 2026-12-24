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

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Media\InstallationPackage;
use App\Framework\Media\MimeTypeService;
use App\Framework\Security\Crypt;
use App\Modules\Mediapool\Repositories\FilesRepository;
use App\Modules\Mediapool\Utils\AbstractMediaHandler;
use App\Modules\Mediapool\Utils\Audio;
use App\Modules\Mediapool\Utils\MediaHandlerFactory;
use App\Modules\Mediapool\Utils\SsrfValidator;
use App\Modules\Mediapool\Utils\Widget;
use Defuse\Crypto\Crypto;
use Doctrine\DBAL\Exception;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use ImagickException;
use League\Flysystem\FilesystemException;
use Psr\Http\Message\ResponseInterface;
use Ramsey\Uuid\Uuid;
use Slim\Psr7\UploadedFile;
use Throwable;

/**
 * UploadService class provides functionality for managing media uploads, including file uploads, external media handling,
 * and integration with metadata and database operations. This class leverages dependencies such as media factories,
 * services, and repositories to handle media processing efficiently.
 */
readonly class UploadService
{
	private const int MAX_REDIRECTS = 3;

	public function __construct(
		private MediaHandlerFactory $mediaHandlerFactory,
		private NodesService        $nodeService,
		private Client              $client,
		private FilesRepository     $mediaRepository,
		private MimeTypeService     $mimeTypeDetector,
		private SsrfValidator       $ssrfValidator,
		private Crypt			          $crypt)
	{
	}

	/**
	 * @param array<string, mixed> $headers
	 * @return array<string,mixed>
	 * @throws GuzzleException
	 */
	public function requestApi(string $apiUrl, array $headers = []): array
	{
		// the stock services do not redirect: a redirect would take the token of the user to another host
		$options = ['allow_redirects' => false];
		if (!empty($headers))
			$options['headers'] = $headers;

		$response = $this->client->request('GET', $apiUrl, $options);

		$decoded  = json_decode($response->getBody()->getContents(), true);

		return is_array($decoded) ? $decoded : [];
	}

	/**
	 * Upload Media and insert them into a database. The filename is a sh256 hash of the file
	 *
	 * if this method finds a media already uploaded, it will create only an entry into the database
	 * and delete the new uploaded file.
	 *
	 * media_id is a UUID to make it more difficult to guess
	 *
	 * @param array<string,string|int|float|bool|array<string,string>> $metadata
	 * @return array<string,bool|string>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws ModuleException
	 */
	public function uploadMediaFile(int $nodeId, int $UID, UploadedFile $uploadedFile, array $metadata): array
	{
		$this->checkNodeUploadable($nodeId);

		if ($uploadedFile->getError() !== UPLOAD_ERR_OK)
			throw $this->createUploadError($uploadedFile->getError());

		// the browsers name different types for a package or none at all
		$preMimeType = InstallationPackage::mimeTypeOf((string) $uploadedFile->getClientFilename()) ?? $uploadedFile->getClientMediaType();
		if ($preMimeType === null)
			throw new ModuleException('mediapool', 'Not able to detect mime type.');

		$mediaHandler = $this->mediaHandlerFactory->createMediaHandler($preMimeType);
		$mediaHandler->setMetadata($metadata);
		$size = $uploadedFile->getSize();
		if ($size === null)
			throw new ModuleException('mediapool', 'Not able to detect size.');

		$mediaHandler->checkFileBeforeUpload($size);
		$uploadPath   = $mediaHandler->uploadFromLocal($uploadedFile);

		return $this->insertDataset($mediaHandler, $uploadPath, $nodeId, $UID);
	}

	/**
	 * @param array<string,string|int|float|bool|array<string,string>> $extMetadata
	 * @return array<string,bool|string>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FilesystemException
	 * @throws ModuleException
	 */
	public function uploadExternalMedia(int $nodeId, int $UID, string $externalLink, array $extMetadata): array
	{
		$this->checkNodeUploadable($nodeId);

		try
		{
			[$finalLink, $options, $response] = $this->headWithCheckedRedirects($externalLink);
			$preMimeType = $response->getHeaderLine('Content-Type');
			// workaround if no content-type sent
			if ($preMimeType === '' && (str_contains($externalLink, 'mp4') ||
					str_contains($externalLink, 'webm') || str_contains($externalLink, 'video')))
				$preMimeType = 'video/mp4';

			$contentLength = $response->getHeaderLine('Content-Length');
			$mediaHandler  = $this->mediaHandlerFactory->createMediaHandler($preMimeType);
			$mediaHandler->checkFileBeforeUpload((int) $contentLength);
			// the GET goes to the checked target directly: a redirect now would lead to an unchecked address
			$options['on_headers'] = static function (ResponseInterface $response) use ($finalLink): void
			{
				if ($response->getStatusCode() >= 300)
					throw new \RuntimeException('Unexpected answer ' . $response->getStatusCode() . ' from ' . $finalLink);
			};
			$uploadPath = $mediaHandler->uploadFromExternal($this->client, $finalLink, $options);
		}
		catch (TransferException $e)
		{
			// a broken link or an unreachable host is a user error, not a server error
			throw new TranslatableModuleException('mediapool', 'external_media_not_loadable', ['url' => $externalLink], $e);
		}

		return $this->insertDataset($mediaHandler, $uploadPath, $nodeId, $UID, $extMetadata);
	}

	/**
	 * Follows the redirects itself: every target is checked and the request to it pinned to the checked IP. Guzzle
	 * would ask the name server again for a new host, which could answer with an address of the own network then.
	 *
	 * @return array{string, array<string,mixed>, ResponseInterface} the last address, its options and its answer
	 * @throws TranslatableModuleException
	 * @throws GuzzleException
	 */
	private function headWithCheckedRedirects(string $url): array
	{
		for ($redirects = 0; ; $redirects++)
		{
			$options  = $this->pinnedOptions($url);
			$response = $this->client->head($url, $options);
			$location = $response->getHeaderLine('Location');
			$status   = $response->getStatusCode();
			if ($status < 300 || $status >= 400 || $location === '')
				return [$url, $options, $response];

			if ($redirects >= self::MAX_REDIRECTS)
				throw new TranslatableModuleException('mediapool', 'external_media_not_loadable', ['url' => $url]);

			try
			{
				$url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
			}
			catch (\InvalidArgumentException $e)
			{
				throw new TranslatableModuleException('mediapool', 'external_media_not_loadable', ['url' => $url], $e);
			}
		}
	}

	/**
	 * @return array<string,mixed> Guzzle options which bind the host to the checked IP and follow no redirect
	 * @throws TranslatableModuleException
	 */
	private function pinnedOptions(string $url): array
	{
		$resolved = $this->ssrfValidator->validateAndResolveUrl($url);
		$options  = ['allow_redirects' => false];
		// an IP address as host is not resolved by curl, there is nothing to pin
		if ($resolved['host'] !== $resolved['ip'])
		{
			$ip = str_contains($resolved['ip'], ':') ? '[' . $resolved['ip'] . ']' : $resolved['ip'];
			$options['curl'] = [CURLOPT_RESOLVE => ["{$resolved['host']}:{$resolved['port']}:{$ip}"]];
		}

		return $options;
	}

	/**
	 * Add a stream to the media pool.
	 *
	 * @param array{username: string, password: string}|null $streamCredentials
	 * @return array<string,bool|string>
	 * @throws CoreException
	 * @throws ModuleException
	 * @throws Exception
	 */
	public function uploadStream(int $nodeId, int $UID, string $streamName, string $streamUrl, ?array $streamCredentials = null): array
	{
		$this->checkNodeUploadable($nodeId);
		$checksum = $this->crypt->generateRandomString(32);
		
		$metadata = [
			'size'            => 0,
			'dimensions'      => [],
			'duration'        => 0,
			'stream_url'      => $streamUrl
			];

		if ($streamCredentials !== null)
		{
			$metadata['stream_username'] =  Crypto::encrypt($streamCredentials['username'], $this->crypt->getEncryptionKey());
			$metadata['stream_password'] = Crypto::encrypt($streamCredentials['password'], $this->crypt->getEncryptionKey());
		}

		$mediaHandler = $this->mediaHandlerFactory->createMediaHandler('video/x-stream');
		$mediaHandler->createThumbnail($checksum);
		
		$fileData = [
			'media_id'  => Uuid::uuid4()->toString(),
			'node_id'   => $nodeId,
			'UID'       => $UID,
			'checksum'  => $checksum,
			'mimetype'  => 'video/x-stream',
			'metadata'  => json_encode($metadata),
			'filename'  => $streamName,
			'extension' => 'stream',
			'thumb_extension' => $mediaHandler->getThumbExtension(),
			'config_data' => $mediaHandler->getConfigData(),
			'media_description' => '',
			'tags'              => ''
		];

		$this->mediaRepository->insert($fileData);

		return ['success' => true, 'message' => $streamName . ' successful uploaded', 'media_id' => $fileData['media_id']];
	}

	/**
	 * @param array<string,string|int|float|bool|array<string,string>> $extMetadata
	 * @return array<string,bool|string>
	 * @throws ModuleException
	 * @throws FilesystemException
	 * @throws Exception
	 */
	private function insertDataset(AbstractMediaHandler $mediaHandler, string $uploadedPath, int $nodeId, int $UID,
								   array $extMetadata = []): array
	{
		$fileHash = $mediaHandler->determineNewFilename($uploadedPath);
		$dataSet  = $this->mediaRepository->findFirstBy(['checksum' => $fileHash]);
		$pathInfo = pathinfo($uploadedPath);

		if (empty($dataSet))
		{
			$newFilePath = null;
			try
			{
				$mimetype     = $this->mimeTypeDetector->detectFromFile($mediaHandler->getAbsolutePath($uploadedPath));
				$mediaHandler = $this->handlerForDetectedType($mediaHandler, $mimetype);
				// extensions can be wrong we get from mimetype
				$ext         = $this->mimeTypeDetector->determineExtensionByMimeType($mimetype);
				$newFilePath = $mediaHandler->determineNewFilePath($uploadedPath, $fileHash, $ext);
				$mediaHandler->rename($uploadedPath, $newFilePath);
				$mediaHandler->validateStoredFile($newFilePath);
				$mediaHandler->createThumbnail($newFilePath);
				$configData  = $mediaHandler->getConfigData();
				$metadata    = $this->combineMetaData([
					'size'       => $mediaHandler->getFileSize(),
					'dimensions' => $mediaHandler->getDimensions(),
					'duration'   => $mediaHandler->getDuration()
				], $mediaHandler, $extMetadata);
				$extension = pathinfo($newFilePath, PATHINFO_EXTENSION);
				$thumbExtension = $mediaHandler->getThumbExtension();
			}
			catch (Throwable $e)
			{
				// a file which did not pass the checks must not stay in the storage
				if ($newFilePath !== null)
					$mediaHandler->removeUploadedFile($newFilePath);
				$mediaHandler->removeUploadedFile($uploadedPath);

				throw $this->explainFailure($e);
			}
		}
		else
		{
			// the same file: the same measured values. Description, tags and source belong to this upload, not to the
			// entry of another user which happens to have the file
			$stored         = json_decode((string) $dataSet['metadata'], true);
			$measured       = array_intersect_key(is_array($stored) ? $stored : [], array_flip(['size', 'dimensions', 'duration']));
			$mimetype       = $dataSet['mimetype'];
			$configData     = $dataSet['config_data'];
			$metadata       = $this->combineMetaData($measured, $mediaHandler, $extMetadata);
			$extension      = $dataSet['extension'];
			$thumbExtension = $dataSet['thumb_extension'];
		}
		$description = is_string($metadata['description'] ?? null) ? $metadata['description'] : '';
		// the tags of a stock platform, e.g. "beach, sea, sand", have their own field
		$tags = is_string($metadata['tags'] ?? null) ? MediaService::encodeTags(explode(',', $metadata['tags'])) : '';
		unset($metadata['tags']);
		$metadata = json_encode($metadata);
		// the upload has its place in the storage now (or was there already), the directory of the upload is not needed
		$mediaHandler->removeUploadedFile($uploadedPath);

		$fileData = [
			'media_id'  => Uuid::uuid4()->toString(),
			'node_id'   => $nodeId,
			'UID'       => $UID,
			'checksum'  => $fileHash,
			'mimetype'  => $mimetype,
			'metadata'  => $metadata,
			'filename'  => $pathInfo['basename'],
			'extension' => $extension,
			'thumb_extension' => $thumbExtension,
			'config_data' => $configData,
			'media_description' => $description,
			'tags'              => $tags
		];
		$this->mediaRepository->insert($fileData);

		// the browser tags the new media after the upload with their ids
		return ['success' => true, 'message' => $pathInfo['basename'].' successful uploaded', 'media_id' => $fileData['media_id']];
	}

	/**
	 * The handler was chosen by the type which the client or the foreign server named. The checks have to fit the file
	 * itself: a picture named as JSON would pass without limits and without Imagick otherwise.
	 *
	 * @throws TranslatableModuleException when there is no handler for the detected type
	 */
	private function handlerForDetectedType(AbstractMediaHandler $named, string $detected): AbstractMediaHandler
	{
		// finfo does not know the file: the check of the named handler decides (Imagick, ffprobe, the ZIP of a widget)
		if ($detected === 'application/octet-stream')
			return $named;

		// a widget without the extension .wgt is a ZIP archive for finfo; its own check reads the config.xml
		if ($named instanceof Widget && $detected === 'application/zip')
			return $named;

		// the containers of audio are video types for finfo (e.g. audio in WebM or MP4); ffprobe checks the file
		if ($named instanceof Audio && str_starts_with($detected, 'video/'))
			return $named;

		$handler = $this->mediaHandlerFactory->createMediaHandler($detected);
		if ($handler::class === $named::class)
			return $named;

		$handler->setMetadata($named->getMetadata());

		return $handler;
	}

	/**
	 * A file which the libraries can not read is the problem of the file, not of the server: the user gets a text.
	 * The checks of the sizes and the resolution have their own texts already.
	 */
	private function explainFailure(Throwable $e): Throwable
	{
		if ($e instanceof ImagickException || $e instanceof FrameworkException || $e instanceof CoreException)
			return new TranslatableModuleException('mediapool', 'file_not_readable', [], $e);

		return $e;
	}

	/**
	 * Errors the user can fix get a translation, server problems stay technical.
	 */
	private function createUploadError(int $code): ModuleException
	{
		return match ($code)
		{
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => new TranslatableModuleException('mediapool', 'upload_file_too_big'),
			UPLOAD_ERR_PARTIAL    => new TranslatableModuleException('mediapool', 'upload_partial'),
			UPLOAD_ERR_NO_FILE    => new TranslatableModuleException('mediapool', 'upload_no_file'),
			UPLOAD_ERR_NO_TMP_DIR => new ModuleException('mediapool', 'Missing a temporary folder'),
			UPLOAD_ERR_CANT_WRITE => new ModuleException('mediapool', 'Failed to write file to disk'),
			UPLOAD_ERR_EXTENSION  => new ModuleException('mediapool', 'File upload stopped by extension'),
			default               => new ModuleException('mediapool', 'Unknown upload error'),
		};
	}

	/**
	 * We need this bullshit because webapi media recorder do not include durations.
	 * To workaround, we use duration from metadata for ffmpeg lib
	 *
	 * Because we have different of metadata e.g. from stock pools / file uploads etc
	 *  we must combine them and prevent the double handling of duration
	 *
	 * Todo: Fix this when we have a better solution
	 * @param array<string,mixed> $measured size, dimensions and duration of the file
	 * @param array<string,string|int|float|bool|array<string,string>> $extMetadata
	 * @return array<string,mixed>
	 */
	private function combineMetaData(array $measured, AbstractMediaHandler $mediaHandler, array $extMetadata): array
	{
		// the measured values come last: playlists take duration and size from here, the request must not set them.
		// A duration of the client (a recording of the browser has none in the file) reaches it only through ffprobe.
		return array_replace(array_merge($measured, $extMetadata, $mediaHandler->getMetadata()), $measured);
	}

	/**
	 * @throws AccessDeniedException
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	private function checkNodeUploadable(int $nodeId): void
	{
		if (!$this->nodeService->isNodeUploadable($nodeId))
			throw new AccessDeniedException('mediapool', 'node_not_uploadable', ['node_id' => $nodeId]);
	}

}