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
"use strict";
import {WeekTimes} from "./WeekTimes.js";

/**
 * The table of the week: draw a period on a free place of a day, move it, pull it at its edges. With pointer events, so it
 * works with a mouse and a finger. A period stops at the next one.
 */
export class WeekTable
{
	static #STEP  = 15; // minutes
	static #CLICK = 60; // the length of a period after a click without drawing

	#table    = null;
	#template = null;
	#times    = null;
	#onChange = null;
	#drag     = null;

	/**
	 * @param {Function} onChange is called after every change of the times
	 */
	constructor(table, template, times, onChange)
	{
		this.#table    = table;
		this.#template = template;
		this.#times    = times;
		this.#onChange = onChange;
	}

	init()
	{
		for (const element of this.#table.querySelectorAll(".week-day"))
		{
			const day  = Number(element.dataset.day);
			const head = element.parentElement;
			element.addEventListener("pointerdown", event => this.#startDrawing(event, element, day));
			element.addEventListener("pointermove", event => this.#continue(event));
			element.addEventListener("pointerup", () => this.#finish());
			element.addEventListener("pointercancel", () => this.#cancel());
			head.querySelector(".copy-day").addEventListener("click", () => this.#change(() => this.#times.copyDay(day)));
			head.querySelector(".clear-day").addEventListener("click", () => this.#change(() => this.#times.clear(day)));
		}
		this.#render();
	}

	#change(action)
	{
		action();
		this.#render();
		this.#onChange();
	}

	#render()
	{
		for (const element of this.#table.querySelectorAll(".week-day"))
		{
			const day = Number(element.dataset.day);
			element.replaceChildren(...this.#times.periods(day).map(period => this.#createPeriod(element, day, period)));
		}
	}

	#createPeriod(element, day, period)
	{
		const node = this.#createNode(period);
		node.querySelector(".copy-period").addEventListener("click", () => this.#change(() => this.#times.copy(day, period)));
		node.querySelector(".remove-period").addEventListener("click", () => this.#change(() => this.#times.remove(day, period)));
		for (const button of node.querySelectorAll("button"))
			button.addEventListener("pointerdown", event => event.stopPropagation());

		node.addEventListener("pointerdown", event => this.#startChanging(event, element, day, period, node, "move"));
		node.querySelector(".week-handle.start").addEventListener("pointerdown", event => this.#startChanging(event, element, day, period, node, "start"));
		node.querySelector(".week-handle.end").addEventListener("pointerdown", event => this.#startChanging(event, element, day, period, node, "end"));

		return node;
	}

	#createNode(period)
	{
		const node = this.#template.content.querySelector(".week-period").cloneNode(true);
		this.#place(node, period);

		return node;
	}

	#place(node, {start, end})
	{
		node.style.top    = `${start / WeekTimes.DAY * 100}%`;
		node.style.height = `${(end - start) / WeekTimes.DAY * 100}%`;
		node.querySelector(".week-time").textContent = WeekTimes.format(start) + " – " + WeekTimes.format(end);
	}

	/**
	 * The minute of the day under the pointer.
	 */
	#minute(event, element)
	{
		const {top, height} = element.getBoundingClientRect();
		return Math.min(Math.max((event.clientY - top) / height, 0), 1) * WeekTimes.DAY;
	}

	#startDrawing(event, element, day)
	{
		if (event.button !== 0 || this.#drag !== null)
			return;

		const minute = this.#minute(event, element);
		const start  = Math.min(Math.floor(minute / WeekTable.#STEP) * WeekTable.#STEP, WeekTimes.DAY - WeekTable.#STEP);
		const gap    = this.#times.gap(day, start);
		if (gap === null)
			return;

		const period = {start, end: Math.min(start + WeekTable.#STEP, gap.end)};
		const node   = this.#createNode(period);
		element.append(node);
		this.#start(event, {mode: "draw", element, day, node, gap, minute, from: period, period, old: null, isMoved: false});
	}

	#startChanging(event, element, day, period, node, mode)
	{
		event.stopPropagation();
		if (event.button !== 0 || this.#drag !== null)
			return;

		const gap = this.#times.gap(day, period.start, period);
		this.#start(event, {mode, element, day, node, gap, minute: this.#minute(event, element), from: period, period, old: period, isMoved: false});
	}

	#start(event, drag)
	{
		event.preventDefault();
		// the events go on outside of the day
		drag.element.setPointerCapture(event.pointerId);
		this.#drag = drag;
	}

	#continue(event)
	{
		const drag = this.#drag;
		if (drag === null)
			return;

		const minute = this.#minute(event, drag.element);
		const period = this.#calculate(drag, minute);
		if (period.start === drag.period.start && period.end === drag.period.end)
			return;

		drag.period  = period;
		drag.isMoved = true;
		this.#place(drag.node, period);
	}

	#calculate({mode, gap, from, minute: first}, minute)
	{
		const step  = WeekTable.#STEP;
		const limit = value => Math.min(Math.max(value, gap.start), gap.end);
		const delta = Math.round((minute - first) / step) * step;

		switch (mode)
		{
			case "draw":
				return minute >= from.start
					? {start: from.start, end: limit(Math.max(Math.ceil(minute / step) * step, from.start + step))}
					: {start: limit(Math.floor(minute / step) * step), end: from.end};
			case "start":
				return {start: Math.min(limit(from.start + delta), from.end - step), end: from.end};
			case "end":
				return {start: from.start, end: Math.max(limit(from.end + delta), from.start + step)};
			default:
			{
				const length = from.end - from.start;
				const start  = Math.min(limit(from.start + delta), gap.end - length);
				return {start, end: start + length};
			}
		}
	}

	#finish()
	{
		const drag = this.#drag;
		if (drag === null)
			return;

		this.#drag = null;
		if (drag.mode === "draw" && !drag.isMoved)
			drag.period = {start: drag.period.start, end: Math.min(drag.period.start + WeekTable.#CLICK, drag.gap.end)};
		else if (!drag.isMoved)
			return;

		this.#change(() =>
		{
			if (drag.old !== null)
				this.#times.remove(drag.day, drag.old);
			this.#times.add(drag.day, drag.period.start, drag.period.end);
		});
	}

	#cancel()
	{
		this.#drag = null;
		this.#render();
	}
}
