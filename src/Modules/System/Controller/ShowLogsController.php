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

namespace App\Modules\System\Controller;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Auth\UserSession;
use App\Modules\System\Services\AclValidator;
use App\Modules\System\Services\LogFiles;
use Doctrine\DBAL\Exception;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Flash\Messages;
use Slim\Psr7\Factory\StreamFactory;

/**
 * The logs for the module admin of system: the ones of garlic-hub to read and to download, the ones of the web server
 * only to download.
 */
readonly class ShowLogsController
{
	private const string MODULE_NAME = 'system';

	public function __construct(
		private LogFiles $logFiles,
		private AclValidator $aclValidator,
		private UserSession $userSession,
		private Translator $translator,
		private StreamFactory $streamFactory,
		private Messages $flash
	) {}

	/**
	 * GET /system/logs?file=module.log: the list, with a file its text below.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		if (!$this->isAllowed())
			return $this->leave($response);

		$title = $this->translator->translate('logs', self::MODULE_NAME);

		return new PageResponse([
			'main_layout' => ['LANG_PAGE_TITLE' => $title, 'additional_css' => ['/css/system/logs.css'], 'footer_modules' => []],
			'this_layout' => [
				'template' => 'system/logs',
				'data'     => [
					'LANG_PAGE_HEADER' => $title,
					'LANG_FILE'        => $this->translator->translate('logs_file', self::MODULE_NAME),
					'LANG_CHANGED'     => $this->translator->translate('logs_changed', self::MODULE_NAME),
					'LANG_SIZE'        => $this->translator->translate('logs_size', self::MODULE_NAME),
					'LANG_SHOW'        => $this->translator->translate('logs_show', self::MODULE_NAME),
					'LANG_DOWNLOAD'    => $this->translator->translate('download', 'main'),
					'LANG_NO_FILES'    => $this->translator->translate('logs_none', self::MODULE_NAME),
					'areas'            => [
						$this->prepareArea(LogFiles::AREA_HUB, 'logs_hub', true),
						$this->prepareArea(LogFiles::AREA_WEB, 'logs_web', false)
					],
					'open_file'        => $this->prepareOpenFile($request->getQueryParams()['file'] ?? null)
				]
			]
		]);
	}

	/**
	 * GET /system/logs/download/{area}/{file}
	 *
	 * @param array<string,string> $args
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function download(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
	{
		if (!$this->isAllowed())
			return $this->leave($response);

		$path = $this->logFiles->find($args['area'] ?? '', $args['file'] ?? '');
		if ($path === null)
			return $response->withStatus(404);

		$stream = $this->streamFactory->createStreamFromFile($path, 'rb');

		return $response->withBody($stream)
			->withHeader('Content-Type', str_ends_with($path, '.gz') ? 'application/gzip' : 'text/plain; charset=utf-8')
			->withHeader('Content-Disposition', 'attachment; filename="' . basename($path) . '"')
			->withHeader('Content-Length', (string) $stream->getSize())
			->withHeader('X-Content-Type-Options', 'nosniff')
			->withHeader('Cache-Control', 'no-store');
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 */
	private function isAllowed(): bool
	{
		return $this->aclValidator->isModuleAdmin($this->userSession->getUID());
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function leave(ResponseInterface $response): ResponseInterface
	{
		$this->flash->addMessage('error', $this->translator->translate('logs_not_allowed', self::MODULE_NAME));
		return $response->withHeader('Location', '/')->withStatus(302);
	}

	/**
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareArea(string $area, string $langKey, bool $isReadable): array
	{
		$files = [];
		foreach ($this->logFiles->list($area) as $file)
		{
			$files[] = [
				'NAME'        => $file['name'],
				'AREA'        => $area,
				'CHANGED'     => date('Y-m-d H:i', $file['time']),
				'SIZE'        => $file['size'] >= 1048576 ? number_format($file['size'] / 1048576, 1) . ' MB' : number_format($file['size'] / 1024, 1) . ' KB',
				'is_readable' => $isReadable
			];
		}

		return ['LANG_AREA' => $this->translator->translate($langKey, self::MODULE_NAME), 'has_files' => $files !== [], 'files' => $files];
	}

	/**
	 * Only a log of garlic-hub, the ones of the web server are not shown.
	 *
	 * @return list<array<string,mixed>> empty without a file
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareOpenFile(mixed $name): array
	{
		$path = is_string($name) ? $this->logFiles->find(LogFiles::AREA_HUB, $name) : null;
		if ($path === null)
			return [];

		$content = $this->logFiles->read($path);

		return [[
			'NAME'           => basename($path),
			'AREA'           => LogFiles::AREA_HUB,
			'CONTENT'        => (string) $content,
			'is_too_large'   => $content === null,
			'LANG_TOO_LARGE' => $this->translator->translate('logs_too_large', self::MODULE_NAME)
		]];
	}
}
