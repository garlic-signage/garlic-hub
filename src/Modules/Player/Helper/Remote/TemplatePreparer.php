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

namespace App\Modules\Player\Helper\Remote;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Security\CsrfToken;
use App\Framework\Utils\Forms\FormTemplatePreparer;
use App\Modules\Player\Enums\PlayerCommands;
use App\Modules\Player\Helper\NetworkSettings\SettingsFormBuilder;
use App\Shared\Firmware\FirmwareProvider;

/**
 * The page of the remote maintenance: a tab per form. Only garlic-player has all of them, the others get a
 * firmware. A player of an unknown model has only the connectivity.
 */
class TemplatePreparer
{
	public function __construct(private readonly Translator $translator,
								private readonly CsrfToken $csrfToken,
								private readonly SettingsFormBuilder $networkFormBuilder,
								private readonly FormTemplatePreparer $formTemplatePreparer,
								private readonly FirmwareProvider $firmwareProvider)
	{}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	public function prepare(array $player): array
	{
		$dataSections = $this->networkFormBuilder->buildForm($player);
		$dataSections['title']             = $this->translate('remote_maintenance') . ': ' . $player['player_name'];
		$dataSections['additional_css']    = ['/css/player/edit.css'];
		$dataSections['footer_modules']    = ['/js/player/remote/init.js'];
		$dataSections['template_name']     = 'player/remote';
		$dataSections['form_action']       = '/player/remote/connectivity#connectivity';
		$dataSections['save_button_label'] = $this->translator->translate('save', 'main');

		$tabs     = [...($player['has_firmware'] ? ['commands'] : []), ...($player['has_tasks'] ? ['configuration'] : []), 'connectivity'];
		$template = $this->formTemplatePreparer->prepareUITemplate($dataSections);
		$template['this_layout']['data'] += [
			'CSRF_TOKEN'    => $this->csrfToken->getToken(),
			'PLAYER_ID'     => (int) $player['player_id'],
			'LANG_SAVE'     => $dataSections['save_button_label'],
			'tabs'          => array_map(fn(string $tab): array => ['MODULE' => $tab, 'LANG_MODULE' => $this->translate('remote_' . $tab)], $tabs),
			'no_playlist'   => $player['has_firmware'] && (int) $player['playlist_id'] === 0 ? [['LANG_NO_PLAYLIST' => $this->translate('remote_no_playlist')]] : [],
			'commands'      => $player['has_firmware'] ? [$this->prepareCommands($player)] : [],
			'configuration' => $player['has_tasks'] ? [$this->prepareConfiguration($player)] : []
		];

		return $template;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareCommands(array $player): array
	{
		$commands = [];
		foreach (PlayerCommands::selectable() as $command)
			$commands[] = ['COMMAND' => $command, 'LANG_COMMAND' => $this->translate('command_' . $command), 'CHECKED' => in_array($command, $player['commands'], true) ? 'checked' : ''];

		$firmware = [];
		foreach ($this->firmwareProvider->listFirmware() as $file)
			$firmware[$file['media_id']] = $file['filename'] . ' (' . substr($file['upload_time'], 0, 10) . ')';
		if ($player['firmware'] !== null)
			$firmware += [$player['firmware']['media_id'] => $player['firmware']['filename']];

		return [
			'player_commands'           => $player['has_tasks'] ? [['LANG_EXPLANATION' => $this->translate('commands_explanation'), 'command' => $commands]] : [],
			'LANG_FIRMWARE'             => $this->translate('command_update_firmware'),
			'LANG_FIRMWARE_EXPLANATION' => $this->translate('firmware_explanation'),
			'firmware'                  => $this->prepareOptions($firmware, $player['firmware']['media_id'] ?? '')
		];
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareConfiguration(array $player): array
	{
		$configuration = $player['configuration'];
		$text          = static fn(string $name): string => (string) ($configuration[$name] ?? '');
		$weekdays      = $this->translator->translateArrayForOptions('weekday_selects', 'main');
		$days          = [];
		foreach (Parameters::WEEKDAYS as $day => $key)
			$days[] = ['DAY' => $day, 'LANG_DAY' => $weekdays[$key] ?? $day, 'CHECKED' => in_array($day, $configuration[Parameters::PARAMETER_REBOOT_DAYS] ?? [], true) ? 'checked' : ''];

		$rotations = [];
		foreach (Parameters::ROTATIONS as $rotation)
			$rotations[$rotation] = $rotation . '°';

		$standbyModes = [];
		foreach (Parameters::STANDBY_MODES as $mode)
			$standbyModes[$mode] = $this->translate('standby_' . $mode);

		return [
			'LANG_EXPLANATION'         => $this->translate('configuration_explanation'),
			'pending'                  => in_array(PlayerCommands::UPDATE_CONFIGURATION->value, $player['commands'], true) ? [['LANG_PENDING' => $this->translate('configuration_pending')]] : [],
			'LANG_PLAYER_NAME'         => $this->translate('player_name'),
			'PLAYER_NAME'              => $player['entered_name'] ?? $player['player_name'],
			'LANG_CONTENT_URL'         => $this->translate('content_url'),
			'CONTENT_URL'              => $text(Parameters::PARAMETER_CONTENT_URL),
			'STORED_CONTENT_URL'       => $player['stored_content_url'] ?? $text(Parameters::PARAMETER_CONTENT_URL),
			'LANG_CONFIRM_CONTENT_URL' => $this->translate('confirm_content_url'),
			'LANG_VOLUME'              => $this->translate('volume'),
			'VOLUME'                   => $text(Parameters::PARAMETER_VOLUME),
			'LANG_BRIGHTNESS'          => $this->translate('brightness'),
			'BRIGHTNESS'               => $text(Parameters::PARAMETER_BRIGHTNESS),
			'LANG_ROTATION'            => $this->translate('rotation'),
			'rotation'                 => $this->prepareOptions($rotations, $text(Parameters::PARAMETER_ROTATION)),
			'LANG_STANDBY_MODE'        => $this->translate('standby_mode'),
			'standby_mode'             => $this->prepareOptions($standbyModes, $text(Parameters::PARAMETER_STANDBY_MODE)),
			'LANG_REBOOT_TIME'         => $this->translate('reboot_time'),
			'REBOOT_TIME'              => $configuration[Parameters::PARAMETER_REBOOT_TIME] ?? '03:00',
			'LANG_REBOOT_DAYS'         => $this->translate('reboot_days'),
			'reboot_day'               => $days
		];
	}

	/**
	 * @param array<int|string,string> $options
	 * @return list<array{OPTION: string, LANG_OPTION: string, SELECTED: string}>
	 */
	private function prepareOptions(array $options, string $selected): array
	{
		$result = [];
		foreach ($options as $option => $label)
			$result[] = ['OPTION' => (string) $option, 'LANG_OPTION' => $label, 'SELECTED' => (string) $option === $selected ? 'selected' : ''];

		return $result;
	}

	/**
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function translate(string $key): string
	{
		return $this->translator->translate($key, 'player');
	}
}
