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
import {assertEquals} from "@std/assert";
import {WeekTimes}    from "@js/player/screen-times/WeekTimes.js";

const JSON_OF_THE_HUB = '[{"day":0,"periods":[{"start":"08:00","end":"12:15"},{"start":"13:00","end":"00:00"}]},{"day":6,"periods":[{"start":"00:00","end":"01:00"}]}]';

const list = (times, day) => times.periods(day).map(({start, end}) => [start, end]);

Deno.test("the times are read and written in the format of the hub", () =>
{
	const times = WeekTimes.fromJson(JSON_OF_THE_HUB);

	assertEquals(list(times, 0), [[480, 735], [780, 1440]]);
	assertEquals(times.toJson(), JSON_OF_THE_HUB);
	assertEquals(WeekTimes.fromJson("[]").toJson(), "[]");
	assertEquals([WeekTimes.format(485), WeekTimes.format(1440)], ["08:05", "24:00"]);
});

Deno.test("only free times are added, a period may touch another one", () =>
{
	const times = new WeekTimes();
	assertEquals(times.add(1, 600, 720), true);
	for (const [start, end] of [[600, 720], [630, 660], [540, 615], [700, 800], [540, 800], [-15, 60], [1400, 1455], [900, 900]])
		assertEquals(times.add(1, start, end), false, `${start}-${end}`);

	assertEquals([times.add(1, 720, 780), times.add(1, 540, 600)], [true, true]);
	assertEquals(list(times, 1), [[540, 600], [600, 720], [720, 780]]);
});

Deno.test("the gap ends at the neighbours", () =>
{
	const times = new WeekTimes();
	times.add(2, 60, 120);
	times.add(2, 300, 360);
	const [first] = times.periods(2);

	assertEquals(times.gap(2, 200), {start: 120, end: 300});
	assertEquals(times.gap(2, 0), {start: 0, end: 60});
	assertEquals(times.gap(2, 360), {start: 360, end: 1440});
	assertEquals([times.gap(2, 60), times.gap(2, 119)], [null, null]);
	assertEquals(times.gap(2, 60, first), {start: 0, end: 300});
});

Deno.test("a copy goes to the days on which the time is free", () =>
{
	const times = new WeekTimes();
	times.add(0, 480, 600);
	times.add(0, 720, 780);
	times.add(3, 540, 550);

	times.copy(0, times.periods(0)[0]);
	assertEquals([0, 1, 3, 6].map(day => list(times, day)), [[[480, 600], [720, 780]], [[480, 600]], [[540, 550]], [[480, 600]]]);

	times.copyDay(0);
	assertEquals([list(times, 1), list(times, 3)], [[[480, 600], [720, 780]], [[540, 550], [720, 780]]]);
});

Deno.test("a period or a whole day is removed", () =>
{
	const times = WeekTimes.fromJson(JSON_OF_THE_HUB);
	times.remove(0, times.periods(0)[0]);
	assertEquals(list(times, 0), [[780, 1440]]);

	times.clear(0);
	assertEquals([list(times, 0), list(times, 6)], [[], [[0, 60]]]);
});
