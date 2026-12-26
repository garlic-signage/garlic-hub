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

namespace App\Shared\Branding;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Shared\Audit\AuditAction;
use App\Shared\Audit\AuditLog;
use Doctrine\DBAL\Exception;
use Psr\Log\LoggerInterface;

/**
 * The design of the installation: colors, logo and favicon. The values in branding.json count, the stylesheet is made of
 * them and is written again when it is missing.
 *
 * @phpstan-import-type Branding from BrandingStore
 */
readonly class BrandingService
{
	/** the value of an image in the form which stays as it is */
	public const string KEEP_IMAGE = 'keep';

	/** the logo is loaded with every page */
	public const int MAX_IMAGE_SIZE = 1048576;

	private const string MODULE_NAME = 'system';
	private const array IMAGES       = ['logo', 'favicon'];
	private const string DEFAULT_IMAGE_URL = '/images/logo.svg';

	public function __construct(
		private BrandingStore $store,
		private BrandingFiles $files,
		private BrandingStylesheet $stylesheet,
		private BrandingImageProvider $imageProvider,
		private AuditLog $auditLog,
		private LoggerInterface $logger
	) {}

	/**
	 * @return array{branding_css:list<string>, LOGO_URL:string, FAVICON_URL:string}
	 */
	public function findForLayout(): array
	{
		$branding = $this->store->load();
		if ($branding === null)
			return ['branding_css' => [], 'LOGO_URL' => self::DEFAULT_IMAGE_URL, 'FAVICON_URL' => self::DEFAULT_IMAGE_URL];

		return [
			'branding_css' => $this->provideStylesheet($branding),
			'LOGO_URL'     => $this->imageUrl($branding, 'logo'),
			'FAVICON_URL'  => $this->imageUrl($branding, 'favicon')
		];
	}

	/**
	 * What the design page shows.
	 *
	 * @return array{colors:array<string,array{value:string, default:string}>, images:array<string,array{url:string, default:string, changed:bool}>}
	 */
	public function findSettings(): array
	{
		$branding = $this->store->load();
		$colors   = [];
		foreach (BrandingStylesheet::COLORS as $name => $default)
			$colors[$name] = ['value' => ($branding[$name] ?? '') !== '' ? $branding[$name] : $default, 'default' => $default];

		$images = [];
		foreach (self::IMAGES as $name)
			$images[$name] = [
				'url'     => $branding === null ? self::DEFAULT_IMAGE_URL : $this->imageUrl($branding, $name),
				'default' => self::DEFAULT_IMAGE_URL,
				'changed' => ($branding[$name] ?? '') !== ''
			];

		return ['colors' => $colors, 'images' => $images];
	}

	/**
	 * A color like the default is no change: a later default of an update takes effect. The images are copied, so the
	 * design keeps them when somebody deletes them in the mediapool.
	 *
	 * @param array<string,string> $values the colors as #rrggbb, logo and favicon as media id, '' for the one of
	 *        garlic-hub or KEEP_IMAGE
	 * @throws CoreException
	 * @throws Exception
	 * @throws TranslatableModuleException
	 */
	public function save(int $UID, array $values): void
	{
		$branding = $this->store->load() ?? BrandingStore::DEFAULTS;
		$old      = $branding;
		// every revision has file names of its own: no browser shows an old file from its cache
		$branding['revision']++;

		foreach (BrandingStylesheet::COLORS as $name => $default)
		{
			$color = Color::fromHex($values[$name] ?? '')?->toHex() ?? throw new TranslatableModuleException(self::MODULE_NAME, 'design_invalid_color');
			$branding[$name] = $color === $default ? '' : $color;
		}

		$sources = [];
		foreach (self::IMAGES as $name)
		{
			$mediaId = $values[$name] ?? self::KEEP_IMAGE;
			if ($mediaId === self::KEEP_IMAGE)
				continue;

			$branding[$name] = '';
			if ($mediaId === '')
				continue;

			$image           = $this->findImage($mediaId);
			$branding[$name] = $name . '-' . $branding['revision'] . '.' . $image['extension'];
			$sources[$branding[$name]] = $image['path'];
		}

		// first the files, then the values: the pages never name a file which is not there yet
		foreach ($sources as $fileName => $path)
			$this->files->copy($path, $fileName);
		$this->files->write($this->stylesheetName($branding), $this->buildStylesheet($branding));

		$this->store->save($branding);
		$this->files->removeAllExcept([$this->stylesheetName($branding), $branding['logo'], $branding['favicon']]);
		$this->recordChanges($UID, $old, $branding);
	}

	/**
	 * @return array{path: string, extension: string, size: int}
	 * @throws TranslatableModuleException
	 */
	private function findImage(string $mediaId): array
	{
		$image = $this->imageProvider->findImage($mediaId) ?? throw new TranslatableModuleException(self::MODULE_NAME, 'design_invalid_image');
		if ($image['size'] > self::MAX_IMAGE_SIZE)
			throw new TranslatableModuleException(self::MODULE_NAME, 'design_image_too_large');

		return $image;
	}

	/**
	 * After an update which derives the colors in another way the file has another name, so it is written again.
	 *
	 * @param Branding $branding
	 * @return list<string> empty when it can not be written: the page has the colors of garlic-hub then
	 */
	private function provideStylesheet(array $branding): array
	{
		$name = $this->stylesheetName($branding);
		if (!$this->files->exists($name))
		{
			try
			{
				$this->files->write($name, $this->buildStylesheet($branding));
			}
			catch (CoreException $e)
			{
				$this->logger->error($e->getMessage());
				return [];
			}
		}

		return [$this->files->url($name)];
	}

	/**
	 * @param Branding $branding
	 */
	private function stylesheetName(array $branding): string
	{
		return 'design-' . $branding['revision'] . '-' . BrandingStylesheet::VERSION . '.css';
	}

	/**
	 * @param Branding $branding
	 */
	private function buildStylesheet(array $branding): string
	{
		return $this->stylesheet->build(
			array_intersect_key($branding, BrandingStylesheet::COLORS),
			$branding['logo'] === '' ? '' : $this->files->url($branding['logo'])
		);
	}

	/**
	 * @param Branding $branding
	 */
	private function imageUrl(array $branding, string $name): string
	{
		return ($branding[$name] ?? '') === '' ? self::DEFAULT_IMAGE_URL : $this->files->url((string) $branding[$name]);
	}

	/**
	 * @param array<string,int|string> $before
	 * @param array<string,int|string> $after
	 * @throws Exception
	 */
	private function recordChanges(int $UID, array $before, array $after): void
	{
		$changed = [];
		foreach ([...array_keys(BrandingStylesheet::COLORS), ...self::IMAGES] as $name)
		{
			if ($before[$name] !== $after[$name])
				$changed['design.' . $name] = $after[$name] === '' ? (BrandingStylesheet::COLORS[$name] ?? '') : (string) $after[$name];
		}

		if ($changed !== [])
			$this->auditLog->record($UID, self::MODULE_NAME, AuditAction::SETTINGS_CHANGED, null, null, ['changed' => $changed]);
	}
}
