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

namespace Tests\Integration\Modules\System;

use App\Framework\Config\Config;
use App\Framework\Config\IniConfigLoader;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Mediapool\Services\BrandingImageService;
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\System\Controller\ShowDesignController;
use App\Shared\Branding\BrandingService;
use App\Shared\Layout\LayoutDataProvider;
use DI\Container;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use Slim\Flash\Messages;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Tests\Integration\Support\ContainerTestCase;

/**
 * The design page and what every page gets of it. Users: 1 admin (module admin of system), 2 anna without rights.
 */
#[Group('acl')]
class DesignTest extends ContainerTestCase
{
	private const array DEFAULTS = ['accent_color' => '#007a50', 'secondary_color' => '#007a50', 'link_color' => '#066b6c'];

	private string $systemDir;
	private string $brandingDir;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('mediapool/nodes.sql');
		$this->systemDir   = self::runtimeDir() . '/design-system';
		$this->brandingDir = self::runtimeDir() . '/branding';
		$this->clean();
		@mkdir($this->systemDir . '/var/storage/mediapool/originals', 0775, true);

		// the files of the test are not those of the installation
		$config = new Config(new IniConfigLoader(dirname(__DIR__, 4) . '/config/settings'), ['systemDir' => $this->systemDir], []);
		static::assertInstanceOf(Container::class, $this->container);
		$this->container->set(BrandingImageService::class, new BrandingImageService($this->container->get(MediaService::class), $config));
	}

	protected function tearDown(): void
	{
		$this->clean();
		parent::tearDown();
	}

	private function clean(): void
	{
		foreach ([$this->brandingDir, $this->systemDir . '/var/storage/mediapool/originals'] as $directory)
			array_map(unlink(...), glob($directory . '/*') ?: []);
		if (is_file($this->settingsFile()))
			unlink($this->settingsFile());
	}

	private function settingsFile(): string
	{
		return self::runtimeDir() . '/settings/branding.json';
	}

	private function giveMedium(string $mediaId, string $extension, string $mimeType, string $content): void
	{
		$this->connection->insert('mediapool_files', [
			'media_id' => $mediaId, 'node_id' => 1, 'deleted' => 0, 'UID' => 1, 'upload_time' => '2026-12-26 10:00:00',
			'checksum' => 'c' . $mediaId, 'mimetype' => $mimeType, 'filename' => $mediaId . '.' . $extension, 'extension' => $extension
		]);
		file_put_contents($this->systemDir . '/var/storage/mediapool/originals/c' . $mediaId . '.' . $extension, $content);
	}

	/**
	 * @param array<string,mixed> $values
	 */
	private function store(array $values): ResponseInterface
	{
		$request = new ServerRequestFactory()->createServerRequest('POST', '/system/design')->withParsedBody($values + self::DEFAULTS);

		return $this->container->get(ShowDesignController::class)->store($request, new Response());
	}

	private function show(): ResponseInterface
	{
		return $this->container->get(ShowDesignController::class)->show(new ServerRequestFactory()->createServerRequest('GET', '/system/design'), new Response());
	}

	/**
	 * @return array<string,mixed>
	 */
	private function layout(): array
	{
		$data = $this->container->get(LayoutDataProvider::class)->collect(new ServerRequestFactory()->createServerRequest('GET', '/'));

		return array_intersect_key($data, ['branding_css' => 1, 'LOGO_URL' => 1, 'FAVICON_URL' => 1]);
	}

	/**
	 * @return list<string>
	 */
	private function files(): array
	{
		return array_map(basename(...), glob($this->brandingDir . '/*') ?: []);
	}

	private function message(string $type): string
	{
		// the messages of this request are for the next one
		return $_SESSION['slimFlash'][$type][0] ?? '';
	}

	public function testWithoutChangesThePagesHaveTheDesignOfGarlicHub(): void
	{
		static::assertSame(['branding_css' => [], 'LOGO_URL' => '/images/logo.svg', 'FAVICON_URL' => '/images/logo.svg'], $this->layout());
	}

	public function testAGuestGetsTheSavedDesignOnTheLoginPage(): void
	{
		$this->giveMedium('m1', 'png', 'image/png', 'the logo');
		$this->giveMedium('m2', 'svg', 'image/svg+xml', 'the icon');
		$this->actingAs(1);

		$response = $this->store(['accent_color' => '#C00000', 'logo' => 'm1', 'favicon' => 'm2']);

		static::assertSame([302, '/system/design'], [$response->getStatusCode(), $response->getHeaderLine('Location')]);
		$_SESSION = [];
		static::assertSame(['branding_css' => ['/var/branding/design-1-1.css'], 'LOGO_URL' => '/var/branding/logo-1.png', 'FAVICON_URL' => '/var/branding/favicon-1.svg'], $this->layout());
		static::assertSame(['design-1-1.css', 'favicon-1.svg', 'logo-1.png'], $this->files());
		static::assertSame('the logo', file_get_contents($this->brandingDir . '/logo-1.png'));
		$css = (string) file_get_contents($this->brandingDir . '/design-1-1.css');
		static::assertStringContainsString('--gh-accent-color: #c00000;', $css);
		static::assertStringNotContainsString('--gh-link-text-color', $css, 'A color like the default is no change.');
	}

	public function testAnImageStaysUntilItIsRemoved(): void
	{
		$this->giveMedium('m1', 'png', 'image/png', 'the logo');
		$this->actingAs(1);
		$this->store(['logo' => 'm1']);

		$this->store(['logo' => 'keep']);
		static::assertSame(['design-2-1.css', 'logo-1.png'], $this->files());

		$this->store(['logo' => '']);
		static::assertSame(['design-3-1.css'], $this->files());
		static::assertSame('/images/logo.svg', $this->layout()['LOGO_URL']);
	}

	public function testAMissingStylesheetIsWrittenAgain(): void
	{
		$this->actingAs(1);
		$this->store(['link_color' => '#c00000']);
		unlink($this->brandingDir . '/design-1-1.css');

		$this->layout();

		static::assertStringContainsString('--gh-link-text-color: #c00000;', (string) file_get_contents($this->brandingDir . '/design-1-1.css'));
	}

	/**
	 * Somebody wrote the file by hand: nothing of it gets into the pages unchecked.
	 */
	public function testInvalidValuesInTheFileCountAsNotChanged(): void
	{
		@mkdir(dirname($this->settingsFile()), 0775, true);
		file_put_contents($this->settingsFile(), (string) json_encode(['revision' => 3, 'accent_color' => 'red;}', 'link_color' => '#c00000', 'logo' => '../../secret.png', 'favicon' => ['x']]));

		static::assertSame(['branding_css' => ['/var/branding/design-3-1.css'], 'LOGO_URL' => '/images/logo.svg', 'FAVICON_URL' => '/images/logo.svg'], $this->layout());
		static::assertStringNotContainsString('red', (string) file_get_contents($this->brandingDir . '/design-3-1.css'));

		file_put_contents($this->settingsFile(), '{broken');
		static::assertSame([], $this->layout()['branding_css']);
	}

	/**
	 * @return array<string,array{array<string,mixed>,string}>
	 */
	public static function invalid(): array
	{
		return [
			'no color'        => [['accent_color' => 'red;}'], 'One of the colors is invalid.'],
			'a list'          => [['accent_color' => ['#c00000']], 'One of the colors is invalid.'],
			'unknown medium'  => [['logo' => 'nothing'], 'The image can not be used. Allowed are SVG, PNG, JPG, WebP and GIF.'],
			'no picture'      => [['logo' => 'video'], 'The image can not be used. Allowed are SVG, PNG, JPG, WebP and GIF.'],
			'too large'       => [['favicon' => 'large'], 'The image is too large, the maximum is 1 MB.']
		];
	}

	/**
	 * @param array<string,mixed> $values
	 */
	#[DataProvider('invalid')]
	public function testInvalidValuesChangeNothing(array $values, string $message): void
	{
		$this->giveMedium('video', 'mp4', 'video/mp4', 'a video');
		$this->giveMedium('large', 'png', 'image/png', str_repeat('x', BrandingService::MAX_IMAGE_SIZE + 1));
		$this->actingAs(1);

		$this->store($values);

		static::assertSame($message, $this->message('error'));
		static::assertSame([], $this->files());
		static::assertFileDoesNotExist($this->settingsFile());
	}

	public function testThePageShowsTheStoredValues(): void
	{
		$this->giveMedium('m1', 'png', 'image/png', 'the logo');
		$this->actingAs(1);
		$this->store(['accent_color' => '#c00000', 'logo' => 'm1']);

		$page = $this->show();

		static::assertInstanceOf(PageResponse::class, $page);
		$data = $page->getTemplateData();
		static::assertSame(['accent_color' => '#c00000', 'secondary_color' => '#007a50', 'link_color' => '#066b6c'], array_column($data['colors'], 'VALUE', 'NAME'));
		static::assertSame(['logo' => 'keep', 'favicon' => ''], array_column($data['images'], 'VALUE', 'NAME'));
		static::assertSame(['/var/branding/logo-1.png', '/images/logo.svg'], array_column($data['images'], 'URL'));
	}

	public function testOnlyTheModuleAdminOfSystemChangesTheDesign(): void
	{
		$this->actingAs(2);

		static::assertSame('/', $this->show()->getHeaderLine('Location'));
		static::assertSame('/', $this->store(['accent_color' => '#c00000'])->getHeaderLine('Location'));
		static::assertSame([], $this->layout()['branding_css']);
	}
}
