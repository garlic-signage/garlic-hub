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
import {WeekTable} from "./WeekTable.js";
import {WeekTimes} from "./WeekTimes.js";

document.addEventListener("DOMContentLoaded", function()
{
	const form   = document.querySelector("#screenTimes form");
	const field  = form.querySelector("[name=screen_times]");
	const active = form.querySelector("[name=active]");
	const week   = form.querySelector(".week");
	const times  = WeekTimes.fromJson(field.value);
	const show   = () => week.hidden = !active.checked;

	new WeekTable(week, document.getElementById("weekPeriodTemplate"), times, () => field.value = times.toJson()).init();
	active.addEventListener("change", show);
	show();
});
