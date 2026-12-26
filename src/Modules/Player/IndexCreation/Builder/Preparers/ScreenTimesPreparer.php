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

namespace App\Modules\Player\IndexCreation\Builder\Preparers;

use App\Modules\Player\Helper\ScreenTimes\ScreenTimes;
use DateTimeImmutable;

/**
 * The standby of a player outside of its screen times: it begins when the screen goes off and ends when it goes on.
 */
class ScreenTimesPreparer extends AbstractPreparer implements PreparerInterface
{
	/**
	 * @return list<array<string,mixed>>
	 */
	public function prepare(): array
	{
		if (!$this->playerEntity->getModel()->hasScreenTimes())
			return [];

		$switchTimes = ScreenTimes::fromStored($this->playerEntity->getScreenTimes())->switchTimes();
		if ($switchTimes['on'] === [])
			return [];

		// a date in the past makes the calculation in the player easier
		$date       = new DateTimeImmutable('-1 month')->format('Y-m-d');
		$wallclocks = static fn(array $times): string => implode(';', array_map(static fn(string $time): string => 'wallclock(R/' . $date . $time . '/P1W)', $times));

		return [[
			'BEGIN_WALLCLOCKS' => $wallclocks($switchTimes['off']),
			'END_WALLCLOCKS'   => $wallclocks($switchTimes['on'])
		]];
	}
}
