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

namespace App\Modules\Player\Reports;

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Framework\Xml\XmlParsingException;

/**
 * What a player told about itself in its last system report: device, software, settings and network. It has no history.
 */
readonly class DeviceState
{
	private const string VOLUME = 'hardware.audioOut.0.masterSoundLevel';

	/**
	 * @param string $directory of the last reports of every player
	 */
	public function __construct(private ReportParser $parser, private Config $config, private string $directory) {}

	/**
	 * An external server gets the system reports itself, what is still here is old then.
	 *
	 * @return array{reported_at: string, device: array<string,string>, player: array<string,string>, settings: array<string,string>, network: list<array<string,list<string>>>}|array{} empty without a report
	 * @throws CoreException
	 */
	public function find(string $uuid): array
	{
		if (!$this->config->isSwitchOn('enabled', 'player', 'Reports') || $this->config->getConfigValue('server', 'player', 'Reports') === 'external')
			return [];

		$file = $this->directory . '/' . ReportType::SYSTEM->value . '-' . $uuid . '.xml';
		if (!is_file($file))
			return [];

		try
		{
			$device = $this->parser->parseDevice($file);
			// garlic-player tells the volume from 0 to 1
			$volume = $device['settings'][self::VOLUME] ?? '';
			if (preg_match('/^(0(\.\d+)?|1(\.0+)?)$/D', $volume) === 1)
				$device['settings'][self::VOLUME] = round(100 * (float) $volume) . '%';

			return $device;
		}
		catch (XmlParsingException)
		{
			return [];
		}
	}
}
