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

namespace App\Modules\Playlists\Helper\Compose;

use App\Framework\Helper\Json;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Modules\Playlists\Helper\FillDefault;
use App\Modules\Playlists\Helper\PlaylistProperties;
use App\Modules\Playlists\Helper\TransitionOptions;
use App\Modules\Playlists\Services\PlaylistRelease;
use Doctrine\DBAL\Exception;

/**
 * This class is responsible for preparing various UI templates for playlists.
 * It provides methods to build external editors, multizone editors, and circular editors.
 * These methods structure the template data and layout configuration for use in the application's interface.
 */
readonly class UiTemplatesPreparer
{
	CONST string MODULE_NAME = 'playlists';
	private Translator $translator;
	private RightsChecker $rightsChecker;
	private PlaylistRelease $playlistRelease;
	private MultizonePresets $multizonePresets;
	private TransitionOptions $transitionOptions;

	public function __construct(Translator $translator, RightsChecker $rightsChecker, PlaylistRelease $playlistRelease, MultizonePresets $multizonePresets, TransitionOptions $transitionOptions)
	{
		$this->translator = $translator;
		$this->rightsChecker = $rightsChecker;
		$this->playlistRelease = $playlistRelease;
		$this->multizonePresets = $multizonePresets;
		$this->transitionOptions = $transitionOptions;
	}

	/**
	 * @param array<string,mixed> $playlist
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function buildExternalEditor(array $playlist): array
	{
		$title = $this->translator->translate('external_edit',  self::MODULE_NAME). ' ('.$playlist['playlist_name'].')';
		return [
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css' => [
					'/css/playlists/external.css'
				],
				'footer_modules' => ['/js/playlists/compose/external/init.js']
			],
			'this_layout' => [
				'template' => 'playlists/external', // Template-name
				'data' => [
					'LANG_PAGE_HEADER' => $title,
					'PLAYLIST_ID' => $playlist['playlist_id'],
					'LANG_URL_TO_PLAYLIST' => $this->translator->translate('url_to_playlist', self::MODULE_NAME),
					'LANG_SAVE' => $this->translator->translate('save', 'main'),
					'LANG_CLOSE' => $this->translator->translate('close', 'main'),
				]
			]
		];
	}

	/**
	 * @param array<string,mixed> $playlist
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function buildMultizoneEditor(array $playlist): array
	{
		$exportUnits = [];
		foreach ($this->translator->translateArrayForOptions('export_unit_selects','playlists') as $key => $value)
		{
			$exportUnits[] = ['LANG_OPTION' => $value, 'VALUE_OPTION' => $key];
		}
		// a preset without a translation shows its id
		$presetNames = $this->translator->translateArrayForOptions('multizone_preset_selects', self::MODULE_NAME);
		$presets = [];
		foreach ($this->multizonePresets->load() as $preset)
		{
			$presets[] = ['id' => $preset['id'], 'name' => $presetNames[$preset['id']] ?? $preset['id'], 'zones' => $preset['zones']];
		}
		$title = $this->translator->translate('zone_edit', self::MODULE_NAME). ' ('.$playlist['playlist_name'].')';
		return [
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css' => ['/css/playlists/multizone.css'],
				'footer_scripts' => ['/js/external/fabric.min.js'],
				'footer_modules' => ['/js/playlists/compose/multizone/init.js']
			],
			'this_layout' => [
				'template' => 'playlists/multizone', // Template-name
				'data' => [
					'LANG_PAGE_HEADER' => $title,
					'LANG_DUPLICATE' => $this->translator->translate('duplicate', 'templates'),
					'LANG_DELETE' => $this->translator->translate('delete', 'main'),
					'LANG_MOVE_BACKGROUND' => $this->translator->translate('move_background', 'templates'),
					'LANG_MOVE_BACK'  => $this->translator->translate('move_back', 'templates'),
					'LANG_MOVE_FRONT' => $this->translator->translate('move_front', 'templates'),
					'LANG_MOVE_FOREGROUND' =>  $this->translator->translate('move_foreground', 'templates'),
					'PLAYLIST_ID' => $playlist['playlist_id'],
					'LANG_ADD_ZONE' => $this->translator->translate('add_zone', 'playlists'),
					'LANG_MULTIZONE_PRESETS' => $this->translator->translate('multizone_presets', self::MODULE_NAME),
					'LANG_MULTIZONE_EXPORT_UNIT' => $this->translator->translate('multizone_export_unit', self::MODULE_NAME),
					'export_units' => $exportUnits,
					'LANG_SCREEN_RESOLUTION' =>  $this->translator->translate('screen_resolution', self::MODULE_NAME),
					'LANG_ZOOM' => $this->translator->translate('zoom', 'main'),
					'LANG_WIDTH' => $this->translator->translate('zone_width', self::MODULE_NAME),
					'LANG_HEIGHT' => $this->translator->translate('zone_height', self::MODULE_NAME),
					'LANG_INSERT' => $this->translator->translate('insert', 'main'),
					'LANG_SAVE'  => $this->translator->translate('save', 'main'),
					'LANG_CLOSE' => $this->translator->translate('close', 'main'),
					'LANG_CANCEL' => $this->translator->translate('cancel', 'main'),
					'LANG_TRANSFER' => $this->translator->translate('transfer', 'main'),
					'LANG_PLAYLIST_NAME' => $this->translator->translate('playlist_name', self::MODULE_NAME),
					'LANG_ZONE_PROPERTIES' => $this->translator->translate('zone_properties', self::MODULE_NAME),
					'LANG_ZONES_SELECTS' => $this->translator->translate('zones_select', self::MODULE_NAME),
					'LANG_ZONE_NAME' => $this->translator->translate('zone_name', self::MODULE_NAME),
					'LANG_ZONE_LEFT' => $this->translator->translate('zone_left', self::MODULE_NAME),
					'LANG_ZONE_TOP' => $this->translator->translate('zone_top', self::MODULE_NAME),
					'LANG_ZONE_WIDTH' => $this->translator->translate('zone_width', self::MODULE_NAME),
					'LANG_ZONE_HEIGHT' => $this->translator->translate('zone_height', self::MODULE_NAME),
					'LANG_ZONE_BGCOLOR' => $this->translator->translate('zone_bgcolor', self::MODULE_NAME),
					'LANG_ZONE_TRANSPARENT' => $this->translator->translate('zone_transparent', self::MODULE_NAME),
					'LANG_JS' => Json::encodeForScript([
						'confirm_close' => $this->translator->translate('confirm_close_editor', self::MODULE_NAME),
						'confirm_preset' => $this->translator->translate('confirm_multizone_preset', self::MODULE_NAME),
						'presets' => $this->translator->translate('multizone_presets', self::MODULE_NAME),
						'close' => $this->translator->translate('close', 'main'),
						...$this->buildReleaseTexts()
					]),
					...$this->buildExportButton($playlist),
					// the state of the export button, see PlaylistsProperties.js
					'EXPORT_STATE_JS' => Json::encodeForScript([
						'release_status' => $playlist['release_status'] ?? '',
						'export_time' => $playlist['export_time'] ?? '',
						'last_update' => $playlist['last_update'] ?? ''
					]),
					'PRESETS_JS' => Json::encodeForScript(['presets' => $presets])
				]
			]
		];
	}

	/**
	 * @param array<string,mixed> $playlist
	 * @param bool $canFillWithAi the user has an AI for texts: it suggests media on a theme
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	public function buildCircularEditor(array $playlist, bool $canFillWithAi = false): array
	{
		$title = $this->translator->translate('composer', self::MODULE_NAME). ' ('.$playlist['playlist_name'].')';
		return [
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css' => [
					'/css/external/wunderbaum.css',
					'/css/external/dragula.min.css',
					'/css/mediapool/selector.css',
					'/css/external/nouislider.min.css',
					'/css/playlists/composer.css',
					'/css/playlists/trigger.css',
					'/css/playlists/conditional-play.css',
					'/css/playlists/item-settings.css',
					'/css/external/glightbox.min.css'
				],
				'footer_scripts' => ['/js/external/glightbox.min.js'],
				'footer_modules' => ['/js/external/dragula.min.js','/js/playlists/compose/standard/init.js']
			],
			'this_layout' => [
				'template' => 'playlists/compose', // Template-name
				'data' => [
					'LANG_PAGE_HEADER' => $title,
					'PLAYLIST_ID' => $playlist['playlist_id'],
					'CMS_EDITION' => $this->rightsChecker->getEdition(),
					'LANG_INSERT' => $this->translator->translate('insert', self::MODULE_NAME),
					'LANG_INSERT_MEDIA' => $this->translator->translate('insert_media', self::MODULE_NAME),
					'can_external_media' => $this->rightsChecker->checkInsertExternalMedia(),
					'can_playlists' => $this->rightsChecker->checkInsertPlaylist($playlist['time_limit']),
					'can_external_playlists' => $this->rightsChecker->checkInsertExternalPlaylist($playlist['time_limit']),
					'can_templates' => $this->rightsChecker->checkInsertTemplates(),
					'can_channels' => $this->rightsChecker->checkInsertChannels(),
					'can_fill_with_ai' => $canFillWithAi ? [
						'LANG_FILL_WITH_AI' => $this->translator->translate('fill_with_ai', self::MODULE_NAME),
						'LANG_AI_THEME' => $this->translator->translate('ai_theme', self::MODULE_NAME),
						'LANG_AI_THEME_HINT' => $this->translator->translate('ai_theme_hint', self::MODULE_NAME),
						'LANG_AI_MINUTES' => $this->translator->translate('ai_minutes', self::MODULE_NAME),
						'LANG_AI_SUGGEST' => $this->translator->translate('ai_suggest', self::MODULE_NAME),
						'LANG_AI_INSERT_CHECKED' => $this->translator->translate('ai_insert_checked', self::MODULE_NAME)
					] : [],
					'LANG_PLAYLIST_DURATION' => $this->translator->translate('duration', self::MODULE_NAME),
					'LANG_TOTAL' => $this->translator->translate('total_media', self::MODULE_NAME),
					'LANG_TOTAL_FILESIZE' => $this->translator->translate('total_filesize', self::MODULE_NAME),
					'has_time_limit' => $this->rightsChecker->checkTimeLimit($playlist['time_limit']),
					'LANG_PLAYLIST_SETTINGS' => $this->translator->translate('settings', self::MODULE_NAME),
					'LANG_SHUFFLE' => $this->translator->translate('shuffle', self::MODULE_NAME),
					'LANG_FILL_DEFAULT' => $this->translator->translate('fill_default', self::MODULE_NAME),
					'fill_default' => $this->buildFillDefaults(),
					'LANG_TRANSITION' => $this->translator->translate('transition', self::MODULE_NAME),
					'transitions' => $this->transitionOptions->build('inherit_settings', PlaylistProperties::fromStored($playlist['properties'] ?? null)->transition->value),
					'LANG_JS' => Json::encodeForScript([
						'picking_all' => $this->translator->translate('all', self::MODULE_NAME),
						...$this->buildReleaseTexts(),
						'ai_inserted' => $this->translator->translate('ai_inserted', self::MODULE_NAME)
					]),
					'LANG_PICKING_MEDIA_PER_CYCLE' => $this->translator->translate('picking_media_per_cycle', self::MODULE_NAME),
					...$this->buildExportButton($playlist),
					'LANG_PLAYLIST_PREVIEW' => $this->translator->translate('preview', self::MODULE_NAME),
					'LANG_SETTINGS' => $this->translator->translate('settings', 'main'),
					'LANG_ITEM_NAME' => $this->translator->translate('item_name', self::MODULE_NAME),
					'LANG_SAVE' => $this->translator->translate('save', 'main'),
					'LANG_CANCEL' => $this->translator->translate('cancel', 'main')
				]
			]
		];
	}

	/**
	 * Which one is selected the script sets, like the shuffle.
	 *
	 * @return list<array{OPTION: string, LANG_OPTION: string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function buildFillDefaults(): array
	{
		$names   = $this->translator->translateArrayForOptions('fill_default_selects', self::MODULE_NAME);
		$options = [];
		foreach (FillDefault::cases() as $case)
			$options[] = ['OPTION' => $case->value, 'LANG_OPTION' => $names[$case === FillDefault::INHERIT ? 'inherit' : $case->value] ?? $case->value];

		return $options;
	}

	/**
	 * While the release is on, a user who may not export asks for the release with the same button,
	 * the admin sees whether the playlist waits for him.
	 *
	 * @param array<string,mixed> $playlist
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws Exception
	 * @throws FrameworkException
	 */
	private function buildExportButton(array $playlist): array
	{
		$requestRelease = !$this->playlistRelease->mayExport($playlist);
		$releaseWaiting = [];
		if ($this->playlistRelease->isEnabled() && !$requestRelease)
			$releaseWaiting = ['LANG_RELEASE_REQUESTED' => $this->translator->translate('release_requested', self::MODULE_NAME)];

		return [
			'LANG_PLAYER_EXPORT' => $this->translator->translate($requestRelease ? 'request_release' : 'player_export', self::MODULE_NAME),
			'RELEASE_REQUEST' => $requestRelease ? '1' : '0',
			'release_waiting' => $releaseWaiting
		];
	}

	/**
	 * The texts of the export button in the script of the page.
	 *
	 * @return array<string,string>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function buildReleaseTexts(): array
	{
		return [
			'request_release' => $this->translator->translate('request_release', self::MODULE_NAME),
			'release_requested' => $this->translator->translate('release_requested', self::MODULE_NAME),
			'released' => $this->translator->translateArrayForOptions('release_status_selects', self::MODULE_NAME)['released'] ?? ''
		];
	}
}
