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

/**
 * The periods of a week in which the screen is on, in minutes of the day. The days count from Monday = 0. Two periods of a
 * day never overlap.
 */
export class WeekTimes
{
	static DAY = 1440;

	#days = [[], [], [], [], [], [], []];

	/**
	 * @param {string} json the format of the database, a period until midnight ends at 00:00
	 */
	static fromJson(json)
	{
		const times = new WeekTimes();
		for (const {day, periods} of JSON.parse(json))
			for (const {start, end} of periods)
				times.add(day, WeekTimes.#parse(start), WeekTimes.#parse(end) || WeekTimes.DAY);

		return times;
	}

	static format(minutes)
	{
		return String(Math.floor(minutes / 60)).padStart(2, "0") + ":" + String(minutes % 60).padStart(2, "0");
	}

	static #parse(time)
	{
		const [hours, minutes] = time.split(":").map(Number);
		return hours * 60 + minutes;
	}

	toJson()
	{
		const days = [];
		for (const [day, periods] of this.#days.entries())
		{
			if (periods.length > 0)
				days.push({day, periods: periods.map(({start, end}) => ({start: WeekTimes.format(start), end: WeekTimes.format(end % WeekTimes.DAY)}))});
		}

		return JSON.stringify(days);
	}

	periods(day)
	{
		return this.#days[day];
	}

	/**
	 * The free time around a minute.
	 *
	 * @param {object|null} except a period which does not count, because it is moved
	 * @returns {{start: number, end: number}|null} null inside a period
	 */
	gap(day, minute, except = null)
	{
		let start = 0;
		let end   = WeekTimes.DAY;
		for (const period of this.#days[day])
		{
			if (period === except)
				continue;
			if (minute >= period.start && minute < period.end)
				return null;
			if (period.end <= minute)
				start = Math.max(start, period.end);
			else
				end = Math.min(end, period.start);
		}

		return {start, end};
	}

	/**
	 * @returns {boolean} false when the time is not free
	 */
	add(day, start, end)
	{
		if (start < 0 || end > WeekTimes.DAY || start >= end || this.#days[day].some(period => start < period.end && end > period.start))
			return false;

		this.#days[day].push({start, end});
		this.#days[day].sort((a, b) => a.start - b.start);

		return true;
	}

	remove(day, period)
	{
		this.#days[day] = this.#days[day].filter(other => other !== period);
	}

	clear(day)
	{
		this.#days[day] = [];
	}

	/**
	 * To all other days on which this time is free.
	 */
	copy(day, period)
	{
		for (const other of this.#days.keys())
		{
			if (other !== day)
				this.add(other, period.start, period.end);
		}
	}

	copyDay(day)
	{
		for (const period of this.#days[day])
			this.copy(day, period);
	}
}
