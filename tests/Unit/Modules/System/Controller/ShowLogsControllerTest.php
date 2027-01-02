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

namespace Tests\Unit\Modules\System\Controller;

use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Auth\UserSession;
use App\Modules\System\Controller\ShowLogsController;
use App\Modules\System\Services\AclValidator;
use App\Modules\System\Services\LogFiles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Slim\Flash\Messages;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Slim\Psr7\Response;
use Tests\Support\MemorySession;

/**
 * The page of the logs: only for the module admin, the logs of the web server only as a download and no other file.
 */
class ShowLogsControllerTest extends TestCase
{
	private string $dir;
	/** @var array<mixed>|\ArrayAccess<string,mixed>|null the session array of the flash messages */
	private array|\ArrayAccess|null $flashStorage = [];
	private bool $isModuleAdmin = true;

	protected function setUp(): void
	{
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/garlic-logs-page-' . bin2hex(random_bytes(4));
		mkdir($this->dir . '/logs', 0777, true);
		mkdir($this->dir . '/weblogs');
		file_put_contents($this->dir . '/secret.log', 'secret');
		file_put_contents($this->dir . '/logs/module.log', "first\n<b>last</b>\n");
		file_put_contents($this->dir . '/logs/module.log.1', 'yesterday');
		file_put_contents($this->dir . '/logs/module.log.2.gz', (string) gzencode('two days ago'));
		file_put_contents($this->dir . '/logs/module.log.10.gz', (string) gzencode('ten days ago'));
		file_put_contents($this->dir . '/logs/notes.txt', 'no log');
		symlink($this->dir . '/secret.log', $this->dir . '/logs/link.log');
		file_put_contents($this->dir . '/weblogs/access.log', 'GET /');
	}

	protected function tearDown(): void
	{
		foreach (['/logs', '/weblogs'] as $directory)
		{
			foreach ((array) glob($this->dir . $directory . '/*') as $file)
				unlink((string) $file);
			rmdir($this->dir . $directory);
		}
		unlink($this->dir . '/secret.log');
		rmdir($this->dir);
		parent::tearDown();
	}

	private function controller(): ShowLogsController
	{
		$session = new MemorySession();
		$session->set('user', ['UID' => 1, 'username' => 'admin', 'locale' => 'en_US']);
		$translator = $this->createStub(Translator::class);
		$translator->method('translate')->willReturnCallback(static fn(string $key, string $module): string => $module . '.' . $key);
		$aclValidatorStub = $this->createStub(AclValidator::class);
		$aclValidatorStub->method('isModuleAdmin')->willReturn($this->isModuleAdmin);

		return new ShowLogsController(
			new LogFiles($this->dir . '/logs', $this->dir . '/weblogs'),
			$aclValidatorStub,
			new UserSession($session),
			$translator,
			new StreamFactory(),
			new Messages($this->flashStorage)
		);
	}

	/**
	 * @return array<string,mixed> the data of the template
	 */
	private function show(mixed $file = null): array
	{
		$request  = new ServerRequestFactory()->createServerRequest('GET', '/system/logs')->withQueryParams($file === null ? [] : ['file' => $file]);
		$response = $this->controller()->show($request, new Response());
		static::assertInstanceOf(PageResponse::class, $response);

		return $response->getTemplateData();
	}

	private function download(string $area, string $file): ResponseInterface
	{
		return $this->controller()->download(new ServerRequestFactory()->createServerRequest('GET', '/system/logs/download/x/y'), new Response(), ['area' => $area, 'file' => $file]);
	}

	private function assertLeaves(ResponseInterface $response): void
	{
		static::assertSame([302, '/', ''], [$response->getStatusCode(), $response->getHeaderLine('Location'), (string) $response->getBody()]);
		static::assertIsArray($this->flashStorage);
		static::assertSame(['error' => ['system.logs_not_allowed']], $this->flashStorage['slimFlash']);
	}

	#[Group('units')]
	public function testOnlyTheModuleAdminSeesThePage(): void
	{
		$this->isModuleAdmin = false;

		$this->assertLeaves($this->controller()->show(new ServerRequestFactory()->createServerRequest('GET', '/system/logs'), new Response()));
	}

	#[Group('units')]
	public function testOnlyTheModuleAdminGetsADownload(): void
	{
		$this->isModuleAdmin = false;

		$this->assertLeaves($this->download('weblogs', 'access.log'));
	}

	#[Group('units')]
	public function testTheListHasTheLogsWithTheNewestFirst(): void
	{
		$data = $this->show();

		static::assertSame(['module.log', 'module.log.1', 'module.log.2.gz', 'module.log.10.gz'], array_column($data['areas'][0]['files'], 'NAME'));
		static::assertSame(['access.log'], array_column($data['areas'][1]['files'], 'NAME'));
		static::assertSame([true, false], [$data['areas'][0]['files'][0]['is_readable'], $data['areas'][1]['files'][0]['is_readable']]);
		static::assertSame([], $data['open_file']);
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function readable(): array
	{
		return [
			'the current one'  => ['module.log', "first\n<b>last</b>\n"],
			'the one before'   => ['module.log.1', 'yesterday'],
			'a compressed one' => ['module.log.2.gz', 'two days ago'],
		];
	}

	#[Group('units')]
	#[DataProvider('readable')]
	public function testALogIsShownAsAWhole(string $file, string $content): void
	{
		$open = $this->show($file)['open_file'][0];

		static::assertSame([$file, $content, false], [$open['NAME'], $open['CONTENT'], $open['is_too_large']]);
	}

	#[Group('units')]
	public function testALogAboveTheLimitIsOnlyForTheDownload(): void
	{
		file_put_contents($this->dir . '/logs/module.log', str_repeat('x', LogFiles::MAX_SHOWN_BYTES));
		static::assertFalse($this->show('module.log')['open_file'][0]['is_too_large']);

		file_put_contents($this->dir . '/logs/module.log', 'x', FILE_APPEND);
		$open = $this->show('module.log')['open_file'][0];
		static::assertSame(['', true], [$open['CONTENT'], $open['is_too_large']]);
	}

	/**
	 * @return array<string,array{mixed}>
	 */
	public static function notShown(): array
	{
		return [
			'a log of the web server' => ['access.log'],
			'a path'                  => ['../weblogs/access.log'],
			'no log'                  => ['notes.txt'],
			'a link'                  => ['link.log'],
			'missing'                 => ['app.log'],
			'a list'                  => [['module.log']],
		];
	}

	#[Group('units')]
	#[DataProvider('notShown')]
	public function testNothingElseIsShown(mixed $file): void
	{
		static::assertSame([], $this->show($file)['open_file']);
	}

	/**
	 * @return array<string,array{string,string,string}>
	 */
	public static function downloads(): array
	{
		return [
			'a log'                   => ['logs', 'module.log', 'text/plain; charset=utf-8'],
			'a compressed log'        => ['logs', 'module.log.2.gz', 'application/gzip'],
			'a log of the web server' => ['weblogs', 'access.log', 'text/plain; charset=utf-8'],
		];
	}

	#[Group('units')]
	#[DataProvider('downloads')]
	public function testTheDownloadIsTheFileAsItIs(string $area, string $file, string $type): void
	{
		$response = $this->download($area, $file);
		$content  = (string) file_get_contents($this->dir . '/' . $area . '/' . $file);

		static::assertSame([200, $content], [$response->getStatusCode(), (string) $response->getBody()]);
		static::assertSame($type, $response->getHeaderLine('Content-Type'));
		static::assertSame('attachment; filename="' . $file . '"', $response->getHeaderLine('Content-Disposition'));
		static::assertSame((string) strlen($content), $response->getHeaderLine('Content-Length'));
		static::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function noDownloads(): array
	{
		return [
			'a path'          => ['logs', '../secret.log'],
			'a link'          => ['logs', 'link.log'],
			'no log'          => ['logs', 'notes.txt'],
			'missing'         => ['logs', 'app.log'],
			'another area'    => ['weblogs', 'module.log'],
			'an unknown area' => ['', 'secret.log'],
		];
	}

	#[Group('units')]
	#[DataProvider('noDownloads')]
	public function testNothingElseIsDownloaded(string $area, string $file): void
	{
		static::assertSame(404, $this->download($area, $file)->getStatusCode());
	}
}
