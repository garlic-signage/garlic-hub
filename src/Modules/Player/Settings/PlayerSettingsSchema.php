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

namespace App\Modules\Player\Settings;

use App\Shared\Settings\SettingField;
use App\Shared\Settings\SettingsSchema;
use App\Shared\Settings\SettingType;

/**
 * The reports are off by default. An admin decides where all players send them: to garlic-hub or to garlic-analytics, whose
 * API garlic-hub reads them from then.
 * Which ones a player sends is set in its remote maintenance.
 */
final readonly class PlayerSettingsSchema implements SettingsSchema
{
	public function fields(): array
	{
		return [
			new SettingField('Reports', 'enabled', SettingType::SWITCH, 'reports_enabled'),
			new SettingField('Reports', 'server', SettingType::SELECT, 'report_server', options: ['internal', 'external'], dependsOn: 'Reports.enabled', translateOptions: true),
			new SettingField('Reports', 'report_server_url', SettingType::URL, 'report_server_url', dependsOn: 'Reports.server', dependsOnOption: 'external', required: true),
			new SettingField('Reports', 'report_api_url', SettingType::URL, 'report_api_url', dependsOn: 'Reports.server', dependsOnOption: 'external'),
			new SettingField('Reports', 'report_api_key', SettingType::SECRET, 'report_api_key', dependsOn: 'Reports.server', dependsOnOption: 'external')
		];
	}
}
