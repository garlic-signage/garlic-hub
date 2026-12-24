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
import {ReportChart} from "./ReportChart.js";

/* global Chart */
document.addEventListener("DOMContentLoaded", function()
{
	const darkMode = window.matchMedia("(prefers-color-scheme: dark)");
	let charts     = [];

	const draw = () =>
	{
		charts.forEach((chart) => chart.destroy());
		const style       = getComputedStyle(document.documentElement);
		const color       = (name) => style.getPropertyValue(name).trim();
		const reportChart = new ReportChart({text: color("--gh-primary-text-color"), grid: color("--gh-border-color"), surface: color("--gh-surface-color")}, darkMode.matches);
		charts = [...document.querySelectorAll("canvas[data-chart]")].map((canvas) => new Chart(canvas, reportChart.configure(JSON.parse(canvas.dataset.chart))));
	};

	darkMode.addEventListener("change", draw);
	draw();
});
