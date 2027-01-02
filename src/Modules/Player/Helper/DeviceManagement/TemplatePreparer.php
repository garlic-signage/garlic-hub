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

namespace App\Modules\Player\Helper\DeviceManagement;

use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\FrameworkException;
use App\Framework\Localization\Translate\Translator;
use App\Framework\Security\CsrfToken;
use App\Framework\Utils\Forms\FormTemplatePreparer;
use App\Modules\Player\Enums\PlayerCommands;
use App\Modules\Player\Helper\NetworkSettings\SettingsFormBuilder;
use App\Modules\Player\IndexCreation\FetchedIndex;
use App\Modules\Player\Reports\CommandExecutions;
use App\Modules\Player\Reports\DeviceState;
use DateTimeImmutable;
use DateTimeZone;
use League\Flysystem\FilesystemException;

/**
 * The page of the device management: a tab per form. What a player has depends on its model, see PlayerModel.
 * garlic-player without a supervisor has no commands and no configuration, an unknown model no reports, too.
 */
class TemplatePreparer
{
	/** field of the configuration => property in the system report */
	private const array DEVICE_PROPERTIES = [
		Parameters::PARAMETER_CONTENT_URL => 'content.serverUrl',
		Parameters::PARAMETER_VOLUME      => 'hardware.audioOut.0.masterSoundLevel',
		Parameters::PARAMETER_BRIGHTNESS  => 'display.brightness',
		Parameters::PARAMETER_ROTATION    => 'hardware.videoOut.0.rotation',
		Parameters::PARAMETER_REBOOT_TIME => 'schedule.reboot.time',
		Parameters::PARAMETER_REBOOT_DAYS => 'schedule.reboot.days'
	];

	public function __construct(private readonly Translator $translator,
								private readonly CsrfToken $csrfToken,
								private readonly SettingsFormBuilder $networkFormBuilder,
								private readonly FormTemplatePreparer $formTemplatePreparer,
								private readonly CommandExecutions    $commandExecutions,
								private readonly DeviceState          $deviceState,
								private readonly FetchedIndex         $fetchedIndex)
	{}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FilesystemException
	 * @throws FrameworkException
	 */
	public function prepare(array $player): array
	{
		$dataSections = $this->networkFormBuilder->buildForm($player);
		$dataSections['title']             = $this->translate('device_management') . ': ' . $player['player_name'];
		$dataSections['additional_css']    = ['/css/external/wunderbaum.css', '/css/mediapool/selector.css', '/css/player/edit.css'];
		$dataSections['footer_modules']    = ['/js/player/device-management/init.js'];
		$dataSections['template_name']     = 'player/device-management';
		$dataSections['form_action']       = '/player/device-management/connectivity#connectivity';
		$dataSections['save_button_label'] = $this->translator->translate('save', 'main');

		$tabs     = ['general', ...($player['has_firmware'] ? ['commands'] : []), ...($player['has_configuration'] ? ['configuration'] : []), ...($player['selectable_reports'] !== [] ? ['reports'] : []), 'connectivity', 'index'];
		$template = $this->formTemplatePreparer->prepareUITemplate($dataSections);
		$template['this_layout']['data'] += [
			'CSRF_TOKEN'    => $this->csrfToken->getToken(),
			'PLAYER_ID'     => (int) $player['player_id'],
			'LANG_SAVE'     => $dataSections['save_button_label'],
			'tabs'          => array_map(fn(string $tab): array => ['MODULE' => $tab, 'LANG_MODULE' => $this->translate('device_management_' . $tab)], $tabs),
			'no_playlist'   => $player['has_firmware'] && (int) $player['playlist_id'] === 0 ? [['LANG_NO_PLAYLIST' => $this->translate('device_management_no_playlist')]] : [],
			'general'       => [[
				'LANG_PLAYER_NAME' => $this->translate('player_name'),
				'PLAYER_NAME'      => $player['entered_name'] ?? $player['player_name'],
				'LANG_REFRESH'     => $this->translate('refresh_time'),
				'REFRESH'          => $player['refresh'],
				'MIN_REFRESH'      => Validator::MIN_REFRESH,
				'MAX_REFRESH'      => Validator::MAX_REFRESH
			]],
			'commands'      => $player['has_firmware'] ? [$this->prepareCommands($player)] : [],
			'configuration' => $player['has_configuration'] ? [$this->prepareConfiguration($player)] : [],
			'reports'       => $player['selectable_reports'] !== [] ? [['report' => $this->prepareReports($player)]] : [],
			'index'         => [$this->prepareIndex($player)]
		];

		return $template;
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FilesystemException
	 * @throws FrameworkException
	 */
	private function prepareIndex(array $player): array
	{
		$content = $this->fetchedIndex->read((string) $player['uuid']);

		return [
			'LANG_NOT_FETCHED' => $this->translate('index_not_fetched'),
			'fetched'          => $content === '' ? [] : [['LANG_LAST_ACCESS' => $this->translate('last_access'), 'LAST_ACCESS' => $player['last_access'], 'CONTENT' => $content]]
		];
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareCommands(array $player): array
	{
		$executions = $player['selectable_reports'] !== [] ? $this->prepareExecutions((string) $player['uuid']) : [];
		$commands   = [];
		foreach ($player['selectable'] as $command)
			$commands[] = $this->prepareCommand($command, $player, $executions);

		$firmware = $this->prepareCommand(PlayerCommands::UPDATE_FIRMWARE->value, $player, $executions);

		return [
			'command'         => $commands,
			'executions'      => $executions === [] ? [] : [['LANG_EXECUTIONS' => $this->translate('report_executions'), 'execution' => $executions]],
			'firmware'        => [[
				'choose'        => $firmware['cancel'] === [] ? [['LANG_CHOOSE_FIRMWARE' => $this->translate('choose_from_mediapool')]] : [],
				'running'       => $player['running_firmware'] === '' ? [] : [['LANG_RUNNING' => $this->translate('firmware_running'), 'RUNNING' => $player['running_firmware']]],
				'FIRMWARE_ID'   => $player['firmware']['media_id'] ?? '',
				'FIRMWARE_NAME' => $player['firmware']['filename'] ?? '',
				'DISABLED'      => $player['firmware'] === null ? 'disabled' : $firmware['DISABLED']
			] + $firmware],
			'LANG_FIRMWARE'   => $firmware['LANG_COMMAND'],
			'LANG_APPLY'      => $this->translator->translate('apply', 'main'),
			'LANG_CANCEL'     => $this->translator->translate('cancel', 'main'),
			'LANG_CLOSE'      => $this->translator->translate('close', 'main')
		];
	}

	/**
	 * The button of a command with its state: it waits for the player, else what the player told about the last time.
	 *
	 * @param array<string,mixed> $player
	 * @param list<array{COMMAND: string, TIME: string, LANG_COMMAND: string, LANG_STATE: string}> $executions the newest first
	 * @return array{COMMAND: string, LANG_COMMAND: string, DISABLED: string, STATE: string, cancel: list<array<string,string>>}
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareCommand(string $command, array $player, array $executions): array
	{
		$isPending = in_array($command, $player['commands'], true);
		$last      = array_find($executions, static fn(array $execution): bool => $execution['COMMAND'] === $command);

		return [
			'COMMAND'      => $command,
			'LANG_COMMAND' => $this->translate('command_' . $command),
			'DISABLED'     => $isPending ? 'disabled' : '',
			'STATE'        => $isPending ? $this->translate('command_waiting') : ($last === null ? '' : $last['LANG_STATE'] . ': ' . $last['TIME']),
			'cancel'       => $isPending ? [['LANG_CANCEL' => $this->translator->translate('cancel', 'main')]] : []
		];
	}

	/**
	 * What the player told about its last commands.
	 *
	 * @return list<array{COMMAND: string, TIME: string, LANG_COMMAND: string, LANG_STATE: string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareExecutions(string $uuid): array
	{
		$rows = [];
		foreach ($this->commandExecutions->find($uuid) as $execution)
		{
			$rows[] = [
				'COMMAND'      => $execution['command']->value,
				'TIME'         => $this->formatTime($execution['updated_at']),
				'LANG_COMMAND' => $this->translate('command_' . $execution['command']->value),
				'LANG_STATE'   => in_array($execution['state'], ['pending', 'completed', 'aborted'], true) ? $this->translate('execution_' . $execution['state']) : $execution['state']
			];
		}

		return $rows;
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

		return $this->prepareDevice((string) $player['uuid'], $weekdays) + [
			'pending'                  => in_array(PlayerCommands::UPDATE_CONFIGURATION->value, $player['commands'], true) ? [['LANG_PENDING' => $this->translate('configuration_pending')]] : [],
			'LANG_CONTENT_URL'         => $this->translate('content_url'),
			'CONTENT_URL'              => $text(Parameters::PARAMETER_CONTENT_URL),
			'STORED_CONTENT_URL'       => $player['stored_content_url'] ?? $text(Parameters::PARAMETER_CONTENT_URL),
			'LANG_CONFIRM_CONTENT_URL' => $this->translate('confirm_content_url'),
			'LANG_VOLUME'              => $this->translate('volume'),
			'VOLUME'                   => $text(Parameters::PARAMETER_VOLUME),
			'LANG_BRIGHTNESS'          => $this->translate('brightness'),
			'BRIGHTNESS'               => $text(Parameters::PARAMETER_BRIGHTNESS),
			'rotation'                 => $player['has_rotation'] ? [['LANG_ROTATION' => $this->translate('rotation'), 'rotation_option' => $this->prepareOptions($rotations, $text(Parameters::PARAMETER_ROTATION))]] : [],
			'standby_mode'             => $player['has_standby_mode'] ? [['LANG_STANDBY_MODE' => $this->translate('standby_mode'), 'standby_option' => $this->prepareOptions($standbyModes, $text(Parameters::PARAMETER_STANDBY_MODE))]] : [],
			'LANG_REBOOT_TIME'         => $this->translate('reboot_time'),
			'REBOOT_TIME'              => $configuration[Parameters::PARAMETER_REBOOT_TIME] ?? '03:00',
			'LANG_REBOOT_DAYS'         => $this->translate('reboot_days'),
			'reboot_day'               => $days
		];
	}

	/**
	 * What is set on the device, as its last system report tells it: a change is there with the next report only.
	 *
	 * @param array<int|string,string> $weekdays
	 * @return array<string,mixed>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareDevice(string $uuid, array $weekdays): array
	{
		$device = $this->deviceState->find($uuid);
		if ($device === [])
			return [];

		$values = [];
		foreach (self::DEVICE_PROPERTIES as $field => $property)
		{
			$value = $device['settings'][$property] ?? '';
			if ($value === '')
				continue;

			$values[$field . '_on_device'] = [['VALUE' => match ($field)
			{
				Parameters::PARAMETER_ROTATION    => ctype_digit($value) ? $value . '°' : $value,
				Parameters::PARAMETER_REBOOT_DAYS => $this->formatWeekdays($value, $weekdays),
				default                           => $value
			}]];
		}
		if ($values === [])
			return [];

		return $values + [
			'LANG_ON_DEVICE' => $this->translate('on_device'),
			'reported'       => [['LANG_REPORTED_AT' => $this->translate('system_reported_at'), 'REPORTED_AT' => $this->formatTime($device['reported_at'])]]
		];
	}

	/**
	 * @param array<int|string,string> $weekdays
	 */
	private function formatWeekdays(string $days, array $weekdays): string
	{
		$names = [];
		foreach (preg_split('/[\s,;]+/', strtolower($days), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $day)
			$names[] = $day === 'none' ? '–' : $weekdays[Parameters::WEEKDAYS[$day] ?? ''] ?? $day;

		return implode(', ', $names);
	}

	/**
	 * @param string $time in UTC
	 */
	private function formatTime(string $time): string
	{
		return new DateTimeImmutable($time, new DateTimeZone('UTC'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i');
	}

	/**
	 * @param array<string,mixed> $player
	 * @return list<array{REPORT: string, LANG_REPORT: string, CHECKED: string}>
	 * @throws CoreException
	 * @throws FrameworkException
	 */
	private function prepareReports(array $player): array
	{
		$reports = [];
		foreach ($player['selectable_reports'] as $report)
			$reports[] = ['REPORT' => $report, 'LANG_REPORT' => $this->translate('report_' . $report), 'CHECKED' => in_array($report, $player['reports'], true) ? 'checked' : ''];

		return $reports;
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
