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
import {createDom}    from "@support/dom.js";
import {WeekTable}    from "@js/player/screen-times/WeekTable.js";
import {WeekTimes}    from "@js/player/screen-times/WeekTimes.js";

const column = day => `<div class="week-column"><div class="week-head"><button class="copy-day"></button><button class="clear-day"></button></div><div class="week-day" data-day="${day}"></div></div>`;

const PERIOD = `<template id="period"><div class="week-period"><span class="week-time"></span><button class="copy-period"></button>
	<button class="remove-period"></button><div class="week-handle start"></div><div class="week-handle end"></div></div></template>`;

/**
 * A day is 1440 pixels high, so a pixel is a minute. It begins at 100.
 */
function createTable(json = "[]")
{
	const dom     = createDom(`<div class="week">${[0, 1, 2, 3, 4, 5, 6].map(column).join("")}</div>${PERIOD}`);
	const times   = WeekTimes.fromJson(json);
	const changes = [];
	const day     = number => dom.document.querySelector(`.week-day[data-day="${number}"]`);
	for (const element of dom.document.querySelectorAll(".week-day"))
	{
		element.getBoundingClientRect = () => ({top: 100, height: 1440});
		element.setPointerCapture     = () => {};
	}
	new WeekTable(dom.document.querySelector(".week"), dom.document.getElementById("period"), times, () => changes.push(times.toJson())).init();

	const send = (element, type, minute, button = 0) =>
	{
		const event = new Event(type, {bubbles: true, cancelable: true});
		Object.assign(event, {clientY: 100 + minute, button, pointerId: 1});
		element.dispatchEvent(event);
	};

	return {
		times, changes, day, send,
		drag: (element, from, ...to) =>
		{
			const target = element.closest(".week-day");
			send(element, "pointerdown", from);
			for (const minute of to)
				send(target, "pointermove", minute);
			send(target, "pointerup", to.at(-1) ?? from);
		},
		click:  (element) => element.dispatchEvent(new Event("click", {bubbles: true})),
		shown:  (number) => [...day(number).querySelectorAll(".week-time")].map(element => element.textContent),
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

const MORNING = '[{"day":0,"periods":[{"start":"08:00","end":"10:00"},{"start":"12:00","end":"13:00"}]}]';

Deno.test("the stored times are shown at their place", () =>
{
	using table = createTable(MORNING);

	assertEquals(table.shown(0), ["08:00 – 10:00", "12:00 – 13:00"]);
	const style = table.day(0).querySelector(".week-period").style;
	assertEquals([parseFloat(style.top).toFixed(2), parseFloat(style.height).toFixed(2)], ["33.33", "8.33"]);
	assertEquals(table.changes, []);
});

Deno.test("drawing gives a period in steps of 15 minutes, down and up", () =>
{
	using table = createTable();

	table.drag(table.day(1), 485, 500, 590);
	assertEquals(table.shown(1), ["08:00 – 10:00"]);

	table.drag(table.day(2), 610, 485);
	assertEquals(table.shown(2), ["08:00 – 10:15"]);
	assertEquals(table.changes.length, 2);
});

Deno.test("a click gives one hour or what is free", () =>
{
	using table = createTable(MORNING);

	table.drag(table.day(0), 840);
	table.drag(table.day(0), 690);
	table.drag(table.day(3), 1439);

	assertEquals(table.shown(0), ["08:00 – 10:00", "11:30 – 12:00", "12:00 – 13:00", "14:00 – 15:00"]);
	assertEquals(table.shown(3), ["23:45 – 24:00"]);
});

Deno.test("a period stops at the next one and at the ends of the day", () =>
{
	using table = createTable(MORNING);

	table.drag(table.day(0), 660, 900);
	assertEquals(table.shown(0), ["08:00 – 10:00", "11:00 – 12:00", "12:00 – 13:00"]);

	table.drag(table.day(0).querySelectorAll(".week-period")[2], 740, 2000);
	assertEquals(table.shown(0)[2], "23:00 – 24:00");

	table.drag(table.day(0).querySelector(".week-period"), 500, -300);
	assertEquals(table.shown(0)[0], "00:00 – 02:00");
});

Deno.test("the edges are pulled, one step remains", () =>
{
	using table = createTable(MORNING);

	table.drag(table.day(0).querySelector(".week-handle.start"), 480, 448);
	assertEquals(table.shown(0)[0], "07:30 – 10:00");
	table.drag(table.day(0).querySelector(".week-handle.end"), 600, 900);
	assertEquals(table.shown(0)[0], "07:30 – 12:00");
	table.drag(table.day(0).querySelector(".week-handle.end"), 720, 0);
	assertEquals(table.shown(0)[0], "07:30 – 07:45");
	table.drag(table.day(0).querySelector(".week-handle.start"), 450, 900);
	assertEquals(table.shown(0)[0], "07:30 – 07:45");
});

Deno.test("a click on a period, another button and a cancelled gesture change nothing", () =>
{
	using table = createTable(MORNING);

	table.drag(table.day(0).querySelector(".week-period"), 500);
	table.send(table.day(1), "pointerdown", 500, 2);
	table.send(table.day(1), "pointerup", 600, 2);
	table.send(table.day(1), "pointerdown", 500);
	table.send(table.day(1), "pointermove", 700);
	table.send(table.day(1), "pointercancel", 700);
	table.send(table.day(1), "pointerup", 700);

	assertEquals([table.shown(0).length, table.shown(1), table.changes], [2, [], []]);
});

Deno.test("the buttons copy and remove a period or a day", () =>
{
	using table = createTable(MORNING);

	table.click(table.day(0).querySelector(".copy-period"));
	assertEquals([table.shown(1), table.shown(6)], [["08:00 – 10:00"], ["08:00 – 10:00"]]);

	table.click(table.day(0).parentElement.querySelector(".copy-day"));
	assertEquals(table.shown(6), ["08:00 – 10:00", "12:00 – 13:00"]);

	table.click(table.day(6).querySelector(".remove-period"));
	assertEquals(table.shown(6), ["12:00 – 13:00"]);

	table.click(table.day(0).parentElement.querySelector(".clear-day"));
	assertEquals([table.shown(0), table.changes.length], [[], 4]);
	assertEquals(JSON.parse(table.changes.at(-1)).map(({day}) => day), [1, 2, 3, 4, 5, 6]);
});
