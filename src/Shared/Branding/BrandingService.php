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
use ImagickException;
use Psr\Log\LoggerInterface;

/**
 * The design of the installation: product name, colors, logo, favicon and the pictures of the players without a
 * playlist. The values in branding.json count, the stylesheet is made of them and is written again when it is missing or
 * was made of other values.
 *
 * @phpstan-import-type Branding from BrandingStore
 */
readonly class BrandingService
{
	/** the value of an image in the form which stays as it is */
	public const string KEEP_IMAGE = 'keep';

	/** the logo is loaded with every page */
	public const int MAX_IMAGE_SIZE = 1048576;
	public const int MAX_PLACEHOLDER_SIZE = 10485760;

	private const string MODULE_NAME = 'system';
	/** the ones of garlic-hub */
	private const array IMAGES       = [
		'logo'        => self::DEFAULT_IMAGE_URL,
		'favicon'     => self::DEFAULT_IMAGE_URL,
		'unreleased'  => '/smil/defaults/media/unreleased.jpg',
		'no_playlist' => '/smil/defaults/media/ready.jpg'
	];
	/** the pictures of the players: they are converted, so they may be larger */
	private const array PLACEHOLDERS = ['unreleased', 'no_playlist'];
	private const string DEFAULT_IMAGE_URL = '/images/logo.svg';
	private const string STYLESHEET        = 'design.css';

	public function __construct(
		private BrandingStore $store,
		private BrandingFiles $files,
		private BrandingStylesheet $stylesheet,
		private BrandingImageProvider $imageProvider,
		private PlaceholderImage $placeholderImage,
		private AuditLog $auditLog,
		private LoggerInterface $logger,
		private string $defaultName
	) {}

	/**
	 * @return array{APP_NAME:string, branding_css:list<string>, LOGO_URL:string, FAVICON_URL:string}
	 */
	public function findForLayout(): array
	{
		$branding = $this->store->load();
		if ($branding === null)
			return ['APP_NAME' => $this->defaultName, 'branding_css' => [], 'LOGO_URL' => self::DEFAULT_IMAGE_URL, 'FAVICON_URL' => self::DEFAULT_IMAGE_URL];

		return [
			'APP_NAME'     => $branding['product_name'] !== '' ? $branding['product_name'] : $this->defaultName,
			'branding_css' => $this->provideStylesheet($branding),
			'LOGO_URL'     => $this->imageUrl($branding, 'logo'),
			'FAVICON_URL'  => $this->imageUrl($branding, 'favicon')
		];
	}

	public function findProductName(): string
	{
		return ($this->store->load()['product_name'] ?? '') ?: $this->defaultName;
	}

	/**
	 * What the design page shows.
	 *
	 * @return array{product_name:string, default_name:string, colors:array<string,array{value:string, default:string}>, images:array<string,array{url:string, default:string, changed:bool}>, show_player_id:bool, text_position:string, text_align:string, text_color:string}
	 */
	public function findSettings(): array
	{
		$branding = $this->store->load();
		$colors   = [];
		foreach (BrandingStylesheet::COLORS as $name => $default)
			$colors[$name] = ['value' => ($branding[$name] ?? '') !== '' ? $branding[$name] : $default, 'default' => $default];

		$images = [];
		foreach (self::IMAGES as $name => $default)
			$images[$name] = [
				'url'     => $branding === null ? $default : $this->imageUrl($branding, $name),
				'default' => $default,
				'changed' => ($branding[$name] ?? '') !== ''
			];

		$text = $branding ?? BrandingStore::DEFAULTS;

		return ['product_name' => $text['product_name'], 'default_name' => $this->defaultName, 'colors' => $colors, 'images' => $images, 'show_player_id' => $text['show_player_id'], 'text_position' => $text['text_position'], 'text_align' => $text['text_align'], 'text_color' => $text['text_color']];
	}

	/**
	 * A color like the default is no change: a later default of an update takes effect. The images are copied, so the
	 * design keeps them when somebody deletes them in the mediapool.
	 *
	 * @param array<string,string> $values product_name, '' for the one of the installation, the colors as #rrggbb, the images as media id, '' for the one of
	 *        garlic-hub or KEEP_IMAGE. show_player_id is only sent when it is switched on
	 * @throws CoreException
	 * @throws Exception
	 * @throws TranslatableModuleException
	 */
	public function save(int $UID, array $values): void
	{
		$branding = $this->store->load() ?? BrandingStore::DEFAULTS;
		$old      = $branding;
		// every revision has image names of its own: no browser and no player shows an old one from its cache
		$branding['revision']++;

		$productName = trim($values['product_name'] ?? $branding['product_name']);
		if ($productName !== '' && preg_match(BrandingStore::NAME_PATTERN, $productName) !== 1)
			throw new TranslatableModuleException(self::MODULE_NAME, 'design_invalid_name');
		$branding['product_name'] = $productName === $this->defaultName ? '' : $productName;

		foreach (BrandingStylesheet::COLORS as $name => $default)
		{
			$color = Color::fromHex($values[$name] ?? '')?->toHex() ?? throw new TranslatableModuleException(self::MODULE_NAME, 'design_invalid_color');
			$branding[$name] = $color === $default ? '' : $color;
		}

		$branding['show_player_id'] = ($values['show_player_id'] ?? '') === '1';
		$branding['text_position']  = $values['text_position'] ?? $branding['text_position'];
		$branding['text_align']     = $values['text_align'] ?? $branding['text_align'];
		$branding['text_color']     = Color::fromHex($values['text_color'] ?? $branding['text_color'])?->toHex() ?? throw new TranslatableModuleException(self::MODULE_NAME, 'design_invalid_color');
		if (!in_array($branding['text_position'], PlaceholderImage::POSITIONS, true))
			throw new TranslatableModuleException(self::MODULE_NAME, 'setting_invalid', ['setting' => 'text_position']);
		if (!in_array($branding['text_align'], PlaceholderImage::ALIGNMENTS, true))
			throw new TranslatableModuleException(self::MODULE_NAME, 'setting_invalid', ['setting' => 'text_align']);

		$contents = [];
		foreach (array_keys(self::IMAGES) as $name)
		{
			$mediaId = $values[$name] ?? self::KEEP_IMAGE;
			if ($mediaId === self::KEEP_IMAGE)
				continue;

			$branding[$name] = '';
			if ($mediaId === '')
				continue;

			$isPlaceholder   = in_array($name, self::PLACEHOLDERS, true);
			$image           = $this->findImage($mediaId, $isPlaceholder);
			$branding[$name] = $name . '-' . $branding['revision'] . '.' . ($isPlaceholder ? 'jpg' : $image['extension']);
			$contents[$branding[$name]] = $isPlaceholder ? $this->convert($image) : $this->files->read($image['path']);
		}

		// first the files, then the values: the pages never name a file which is not there yet
		foreach ($contents as $fileName => $content)
			$this->files->write($fileName, $content);
		$this->files->write(self::STYLESHEET, $this->buildStylesheet($branding));

		$this->store->save($branding);
		$this->files->removeAllExcept([self::STYLESHEET, ...array_map(static fn(string $name): string => $branding[$name], array_keys(self::IMAGES))]);
		$this->recordChanges($UID, $old, $branding);
	}

	/**
	 * @return array{path: string, extension: string, size: int}
	 * @throws TranslatableModuleException
	 */
	private function findImage(string $mediaId, bool $isPlaceholder): array
	{
		$image = $this->imageProvider->findImage($mediaId);
		if ($image === null || ($isPlaceholder && !isset(PlaceholderImage::FORMATS[$image['extension']])))
			throw new TranslatableModuleException(self::MODULE_NAME, $isPlaceholder ? 'design_invalid_placeholder' : 'design_invalid_image');

		$maxSize = $isPlaceholder ? self::MAX_PLACEHOLDER_SIZE : self::MAX_IMAGE_SIZE;
		if ($image['size'] > $maxSize)
			throw new TranslatableModuleException(self::MODULE_NAME, 'design_image_too_large', ['max' => intdiv($maxSize, 1048576)]);

		return $image;
	}

	/**
	 * @param array{path: string, extension: string, size: int} $image
	 * @throws CoreException
	 * @throws TranslatableModuleException
	 */
	private function convert(array $image): string
	{
		try
		{
			return $this->placeholderImage->convert($image['path'], $image['extension']);
		}
		catch (ImagickException $e)
		{
			$this->logger->error($e->getMessage());
			throw new TranslatableModuleException(self::MODULE_NAME, 'design_invalid_placeholder');
		}
	}

	/**
	 * Written again when it was made of other values, or by a version which derives the colors in another way.
	 *
	 * @param Branding $branding
	 * @return list<string> empty when it can not be written: the page has the colors of garlic-hub then
	 */
	private function provideStylesheet(array $branding): array
	{
		try
		{
			if (!$this->files->exists(self::STYLESHEET) || !str_starts_with($this->files->read($this->files->path(self::STYLESHEET)), $this->stylesheetHead($branding)))
				$this->files->write(self::STYLESHEET, $this->buildStylesheet($branding));
		}
		catch (CoreException $e)
		{
			$this->logger->error($e->getMessage());
			return [];
		}

		return [$this->files->url(self::STYLESHEET)];
	}

	/**
	 * The first line tells of what the stylesheet was made.
	 *
	 * @param Branding $branding
	 */
	private function stylesheetHead(array $branding): string
	{
		return '/* revision ' . $branding['revision'] . ', version ' . BrandingStylesheet::VERSION . " */\n";
	}

	/**
	 * @param Branding $branding
	 */
	private function buildStylesheet(array $branding): string
	{
		return $this->stylesheetHead($branding) . $this->stylesheet->build(
			array_intersect_key($branding, BrandingStylesheet::COLORS),
			$branding['logo'] === '' ? '' : $this->files->url($branding['logo'])
		);
	}

	/**
	 * @param Branding $branding
	 */
	private function imageUrl(array $branding, string $name): string
	{
		return ($branding[$name] ?? '') === '' ? self::IMAGES[$name] : $this->files->url((string) $branding[$name]);
	}

	/**
	 * @param Branding $before
	 * @param Branding $after
	 * @throws Exception
	 */
	private function recordChanges(int $UID, array $before, array $after): void
	{
		$changed = [];
		foreach ($after as $name => $value)
		{
			if ($name !== 'revision' && $before[$name] !== $value)
				$changed['design.' . $name] = $value === '' ? (BrandingStylesheet::COLORS[$name] ?? '') : (is_bool($value) ? (string) (int) $value : (string) $value);
		}

		if ($changed !== [])
			$this->auditLog->record($UID, self::MODULE_NAME, AuditAction::SETTINGS_CHANGED, null, null, ['changed' => $changed]);
	}
}
