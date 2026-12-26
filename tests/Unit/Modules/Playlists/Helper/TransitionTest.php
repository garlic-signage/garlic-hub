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

namespace Tests\Unit\Modules\Playlists\Helper;

use App\Modules\Playlists\Helper\Transition;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

class TransitionTest extends TestCase
{
	#[Group('units')]
	public function testTheDurationCountsOnlyForAnEffect(): void
	{
		foreach (['fade', 'barWipe'] as $type)
		{
			static::assertSame(['transition' => $type, 'transition_duration' => 0.1], Transition::create($type, '0.1')?->toProperties());
			static::assertSame(['transition' => $type, 'transition_duration' => 10.0], Transition::create($type, 10)?->toProperties());
			static::assertNull(Transition::create($type, 0));
			static::assertNull(Transition::create($type, 10.1));
			static::assertNull(Transition::create($type, null));
		}
		static::assertSame(['transition' => 'none'], Transition::create('none', null)?->toProperties());
		static::assertSame([], Transition::create('', 'abc')?->toProperties());
		static::assertNull(Transition::create('dissolve', 1));
		static::assertNull(Transition::create(null, 1));
	}

	#[Group('units')]
	public function testTheMediumNamesTheTransition(): void
	{
		static::assertSame('transIn="default" ', Transition::fromProperties([])->toAttribute());
		static::assertSame('transIn="default" ', Transition::fromProperties(['transition' => 'broken'])->toAttribute());
		static::assertSame('', Transition::fromProperties(['transition' => 'none'])->toAttribute());
		static::assertSame('transIn="fade-300" ', Transition::fromProperties(['transition' => 'fade', 'transition_duration' => 0.3])->toAttribute());
	}

	#[Group('units')]
	public function testOnlyTheOwnTransitionsAreFoundAndEachOnce(): void
	{
		$smil = '<img transIn="fade-300" /><img transIn="default" /><img transIn="barWipe-1500" /><img transIn="fade-300" />'
			. '<img transIn="dissolve-1000" /><img transIn="fade-99999" /><img transIn="none-1000" />';

		$found = Transition::findAll($smil);

		static::assertSame(['fade-300', 'barWipe-1500'], array_keys($found));
		static::assertSame([0.3, 1.5], array_column($found, 'duration'));
		static::assertSame([], Transition::findAll(''));
	}
}
