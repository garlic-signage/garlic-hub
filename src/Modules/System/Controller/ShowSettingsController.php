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

use App\Framework\Controller\RequestInput;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Security\CsrfToken;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Auth\UserSession;
use App\Shared\Settings\SettingField;
use App\Shared\Settings\SettingsService;
use App\Shared\Settings\SettingType;
use App\Shared\Transitions\Transition;
use App\Shared\Transitions\TransitionService;
use App\Shared\Transitions\TransitionType;
use App\Shared\Transitions\TransitionVariant;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Flash\Messages;
use Throwable;

/**
 * The settings page: a tab per module in which the user is module admin, a form per tab. The transitions of the playlists have a tab of their own.
 */
readonly class ShowSettingsController
{
	private const string MODULE_NAME = 'system';

	public function __construct(
		private SettingsService $settingsService,
		private TransitionService $transitionService,
		private UserSession $userSession,
		private Translator $translator,
		private CsrfToken $csrfToken,
		private Messages $flash
	) {}

	/**
	 * @throws Throwable
	 */
	public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$UID     = $this->userSession->getUID();
		$modules = $this->settingsService->findEditableModules($UID);
		if ($modules === [])
		{
			$this->flash->addMessage('error', $this->translator->translate('settings_not_changeable', self::MODULE_NAME));
			return $response->withHeader('Location', '/')->withStatus(302);
		}

		$tabs = [];
		foreach ($modules as $module)
		{
			$tabs[] = $this->prepareTab($module, $this->settingsService->findSettings($UID, $module));
			if ($module === 'playlists')
				$tabs[] = $this->prepareTransitionsTab();
		}

		$title = $this->translator->translate('settings', self::MODULE_NAME);

		return new PageResponse([
			'main_layout' => [
				'LANG_PAGE_TITLE' => $title,
				'additional_css'  => ['/css/system/settings.css'],
				'footer_modules'  => ['/js/system/settings/init.js']
			],
			'this_layout' => [
				'template' => 'system/settings',
				'data'     => [
					'LANG_PAGE_HEADER' => $title,
					'CSRF_TOKEN'       => $this->csrfToken->getToken(),
					'LANG_SAVE'        => $this->translator->translate('save', 'main'),
					'LANG_RESET'       => $this->translator->translate('reset_to_default', self::MODULE_NAME),
					'tabs'             => $tabs
				]
			]
		]);
	}

	/**
	 * @throws Throwable
	 */
	public function store(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input  = RequestInput::of($request->getParsedBody());
		$module = $input->text('module');
		$all    = $input->all();
		$values = is_array($all['settings'] ?? null) ? $all['settings'] : [];
		$reset  = $input->text('reset');

		try
		{
			// the reset buttons have a form of their own: it sends nothing else
			if ($reset !== '')
				$this->settingsService->reset($this->userSession->getUID(), $module, $reset);
			else
				$this->settingsService->save($this->userSession->getUID(), $module, $values);
			$this->flash->addMessage('success', $this->translator->translate('settings_saved', self::MODULE_NAME));
		}
		catch (TranslatableModuleException $e)
		{
			$this->flash->addMessage('error', $this->translator->translateException($e));
		}
		catch (CoreException $e)
		{
			// e.g. var/settings is not writable
			$this->flash->addMessage('error', $this->translator->translate('settings_not_saved', self::MODULE_NAME, ['{reason}' => $e->getMessage()]));
		}

		return $response->withHeader('Location', '/system/settings#' . rawurlencode($module))->withStatus(302);
	}

	/**
	 * @throws Throwable
	 */
	public function storeTransitions(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
	{
		$input = RequestInput::of($request->getParsedBody());
		$rows  = $input->all()['transitions'] ?? [];

		try
		{
			$this->transitionService->save($this->userSession->getUID(), is_array($rows) ? $rows : [], $input->text('default'));
			$this->flash->addMessage('success', $this->translator->translate('settings_saved', self::MODULE_NAME));
		}
		catch (TranslatableModuleException $e)
		{
			$this->flash->addMessage('error', $this->translator->translateException($e));
		}
		catch (CoreException $e)
		{
			$this->flash->addMessage('error', $this->translator->translate('settings_not_saved', self::MODULE_NAME, ['{reason}' => $e->getMessage()]));
		}

		return $response->withHeader('Location', '/system/settings#transitions')->withStatus(302);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function prepareTransitionsTab(): array
	{
		$list  = $this->transitionService->load();
		$texts = [];
		foreach (['name', 'type', 'variant', 'reverse', 'color', 'duration', 'default', 'none', 'add', 'hint'] as $key)
			$texts['LANG_TRANSITION_' . strtoupper($key)] = $this->translator->translate('transition_' . $key, self::MODULE_NAME);
		$texts['LANG_REMOVE'] = $this->translator->translate('remove', 'main');

		$rows = [];
		foreach ($list->transitions as $transition)
			$rows[] = $this->prepareTransitionRow((string) $transition->id, $transition, $transition->id === $list->defaultId);

		return [
			'MODULE'      => 'transitions',
			'LANG_MODULE' => $this->translator->translate('transitions', self::MODULE_NAME),
			'transitions' => [[
				'NONE_CHECKED' => $list->findDefault() === null ? 'checked' : '',
				'rows'         => $rows,
				// the script copies it for a new transition
				'new_row'      => [$this->prepareTransitionRow('new', null, false)]
			] + $texts]
		];
	}

	/**
	 * @return array<string,mixed>
	 */
	private function prepareTransitionRow(string $key, ?Transition $transition, bool $isDefault): array
	{
		$options = fn(string $name, array $cases, ?string $selected): array => array_map(fn(TransitionType|TransitionVariant $case): array => [
			'OPTION'      => $case->value,
			'LANG_OPTION' => $this->translator->translate('transition_' . $name . '_' . $case->value, self::MODULE_NAME),
			'SELECTED'    => $case->value === $selected ? 'selected' : ''
		], $cases);

		// a select for each type, the script shows the one of the chosen type
		$variants = [];
		foreach (TransitionType::cases() as $type)
		{
			if ($type->variants() !== [])
				$variants[] = ['TYPE' => $type->value, 'options' => $options('variant_' . $type->value, $type->variants(), $transition?->variant?->value)];
		}

		return [
			'ROW'        => $key,
			'ID'         => $transition->id ?? '',
			'NAME'       => $transition->name ?? '',
			'COLOR'      => $transition->color ?? Transition::DEFAULT_COLOR,
			'DURATION'   => $transition->duration ?? 1,
			'REVERSE'    => $transition?->isReverse === true ? 'checked' : '',
			'REVERSIBLE' => implode(' ', array_map(static fn(TransitionType $type): string => $type->value, array_filter(TransitionType::cases(), static fn(TransitionType $type): bool => $type->isReversible()))),
			'CHECKED'    => $isDefault ? 'checked' : '',
			'types'      => $options('type', TransitionType::cases(), $transition?->type->value),
			'variants'   => $variants
		];
	}

	/**
	 * @param list<array{field:SettingField, value:string, default:string, changed:bool}> $settings
	 * @return array<string,mixed>
	 */
	private function prepareTab(string $module, array $settings): array
	{
		$values = [];
		foreach ($settings as $setting)
		{
			$values[$setting['field']->section . '.' . $setting['field']->key] = $setting['value'];
		}

		$fields   = [];
		$disabled = [];
		foreach ($settings as $setting)
		{
			$field  = $setting['field'];
			$name   = $field->section . '.' . $field->key;
			// greyed out like its switch or select, too: it comes first in the schema
			$disabled[$name] = $field->dependsOn !== null && (($values[$field->dependsOn] ?? '0') !== ($field->dependsOnOption ?? '1') || ($disabled[$field->dependsOn] ?? false));
			$fields[] = [
				'NAME'          => $name,
				'ID'            => 'setting_' . $module . '_' . $field->section . '_' . $field->key,
				'LANG_LABEL'    => $this->translator->translate($field->label, $module),
				'VALUE'         => $setting['value'],
				// a setting of a switch which is off is greyed out, the script follows the switch
				'DEPENDS_ON'    => $field->dependsOn !== null ? 'setting_' . $module . '_' . str_replace('.', '_', $field->dependsOn) : '',
				'DEPENDS_OPTION' => $field->dependsOnOption ?? '',
				'DISABLED'      => $disabled[$name] ? 'disabled' : '',
				'is_switch'     => $field->type === SettingType::SWITCH ? ['CHECKED' => $setting['value'] === '1' ? 'checked' : ''] : [],
				'is_number'     => $field->type === SettingType::NUMBER ? ['MIN' => $field->min ?? '', 'MAX' => $field->max ?? ''] : [],
				'is_text'       => $field->type === SettingType::TEXT ? [[]] : [],
				'is_url'        => $field->type === SettingType::URL ? [['REQUIRED' => $field->required ? 'required' : '']] : [],
				'is_secret'     => $field->type === SettingType::SECRET ? [['PLACEHOLDER' => $setting['changed'] ? '••••••••' : '']] : [],
				'is_select'     => $field->type === SettingType::SELECT ? ['options' => $this->prepareOptions($module, $field, $setting['value'])] : [],
				'LANG_DEFAULT'  => $setting['default'] === '' ? '' : $this->translator->translate('default_value', self::MODULE_NAME) . ': ' . $this->formatDefault($module, $field, $setting['default']),
				'is_changed'    => $setting['changed'] ? [['LANG_CHANGED' => $this->translator->translate('changed', self::MODULE_NAME)]] : []
			];
		}

		return [
			'MODULE'      => $module,
			'LANG_MODULE' => $this->translator->translate($module, 'menu'),
			'fields'      => $fields
		];
	}

	/**
	 * @return list<array{OPTION:string, LANG_OPTION:string, SELECTED:string}>
	 */
	private function prepareOptions(string $module, SettingField $field, string $value): array
	{
		return array_map(fn(string $option): array => ['OPTION' => $option, 'LANG_OPTION' => $this->optionLabel($module, $field, $option), 'SELECTED' => $option === $value ? 'selected' : ''], $field->options);
	}

	private function optionLabel(string $module, SettingField $field, string $option): string
	{
		return $field->translateOptions ? $this->translator->translate($field->label . '_' . $option, $module) : $option;
	}

	private function formatDefault(string $module, SettingField $field, string $default): string
	{
		if ($field->type !== SettingType::SWITCH)
			return $this->optionLabel($module, $field, $default);

		return $this->translator->translate($default === '1' ? 'value_on' : 'value_off', self::MODULE_NAME);
	}
}
