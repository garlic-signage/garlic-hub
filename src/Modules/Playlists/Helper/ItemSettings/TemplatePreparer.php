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

namespace App\Modules\Playlists\Helper\ItemSettings;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Modules\Playlists\Helper\ExportSmil\Utils\Properties;
use App\Modules\Playlists\Helper\ItemFit;
use App\Modules\Playlists\Helper\Transition;
use App\Modules\Playlists\Helper\TransitionOptions;

/**
 * The form with the settings of an item. It has only the fields the item and the user may have.
 */
readonly class TemplatePreparer
{
	private const string MODULE_NAME = 'playlists';

	public function __construct(private Translator $translator, private AdapterInterface $template) {}

	/**
	 * @param array{disabled:bool, locked:bool, loggable:bool, fit:string, media_align:string, transition:Transition, can_lock:bool, can_log:bool, can_scale:bool, can_transition:bool, ...} $settings
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function render(array $settings): string
	{
		return $this->template->render('playlists/item-settings', [
			'LANG_DISABLED'    => $this->translator->translate('item_disabled', self::MODULE_NAME),
			'DISABLED_CHECKED' => $this->checked($settings['disabled']),
			'can_lock' => $settings['can_lock'] ? [
				'LANG_LOCKED'    => $this->translator->translate('item_locked', self::MODULE_NAME),
				'LOCKED_CHECKED' => $this->checked($settings['locked'])
			] : [],
			'can_log' => $settings['can_log'] ? [
				'LANG_LOGGABLE'    => $this->translator->translate('item_loggable', self::MODULE_NAME),
				'LOGGABLE_CHECKED' => $this->checked($settings['loggable'])
			] : [],
			'can_scale' => $settings['can_scale'] ? [
				'LANG_FIT'         => $this->translator->translate('item_fit', self::MODULE_NAME),
				'LANG_MEDIA_ALIGN' => $this->translator->translate('item_media_align', self::MODULE_NAME),
				'fits'   => $this->options('fit_selects', array_column(ItemFit::cases(), 'value'), $settings['fit']),
				'aligns' => $this->options('media_align_selects', Properties::MEDIA_ALIGNS, $settings['media_align'])
			] : [],
			'can_transition' => $settings['can_transition'] ? [
				'LANG_TRANSITION'          => $this->translator->translate('transition', self::MODULE_NAME),
				'LANG_TRANSITION_DURATION' => $this->translator->translate('transition_duration', self::MODULE_NAME),
				'TRANSITION_DURATION'      => $settings['transition']->duration,
				'transitions'              => TransitionOptions::build($this->translator, 'inherit_playlist', $settings['transition']->type)
			] : []
		]);
	}

	private function checked(bool $value): string
	{
		return $value ? 'checked' : '';
	}

	/**
	 * @param list<string> $values
	 * @return list<array{OPTION:string, LANG_OPTION:string, SELECTED:string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function options(string $selects, array $values, string $selected): array
	{
		$names = $this->translator->translateArrayForOptions($selects, self::MODULE_NAME);

		return array_map(static fn(string $value): array => [
			'OPTION'      => $value,
			'LANG_OPTION' => $names[$value] ?? $value,
			'SELECTED'    => $value === $selected ? 'selected' : ''
		], $values);
	}
}
