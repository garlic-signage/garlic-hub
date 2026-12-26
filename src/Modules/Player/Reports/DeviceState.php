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

use App\Framework\Xml\XmlParsingException;

/**
 * What a player told about itself in its last system report: device, software, settings and network. It has no history.
 */
readonly class DeviceState
{
	/**
	 * @param string $directory of the last reports of every player
	 */
	public function __construct(private ReportParser $parser, private string $directory) {}

	/**
	 * @return array{reported_at: string, device: array<string,string>, player: array<string,string>, settings: array<string,string>, network: list<array<string,list<string>>>}|array{} empty without a report
	 */
	public function find(string $uuid): array
	{
		$file = $this->directory . '/' . ReportType::SYSTEM->value . '-' . $uuid . '.xml';
		if (!is_file($file))
			return [];

		try
		{
			return $this->parser->parseDevice($file);
		}
		catch (XmlParsingException)
		{
			return [];
		}
	}
}
