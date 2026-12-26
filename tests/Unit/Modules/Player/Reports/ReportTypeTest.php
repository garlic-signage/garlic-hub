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

namespace Tests\Unit\Modules\Player\Reports;

use App\Modules\Player\Reports\ReportType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('units')]
class ReportTypeTest extends TestCase
{
	#[DataProvider('provideFileNames')]
	public function testFromFileName(string $fileName, ?ReportType $expected): void
	{
		static::assertSame($expected, ReportType::fromFileName($fileName));
	}

	/**
	 * @return list<array{string, ?ReportType}>
	 */
	public static function provideFileNames(): array
	{
		return [
			['playlog-1a-2b.xml', ReportType::PLAYLOG],
			['task_execution-1a.xml', ReportType::EXECUTION],
			['inventory-1a.xml', ReportType::INVENTORY],
			['connect-1a.xml', null],
			['playlog_hourly-1a.xml', null],
			['other-1a.xml', null],
			['system-1a.xml.tmp', null],
			['.davfs.tmp1234', null],
			["system-1a'.xml", null]
		];
	}
}
