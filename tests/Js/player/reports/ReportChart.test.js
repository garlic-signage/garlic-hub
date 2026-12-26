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
import {ReportChart}  from "@js/player/reports/ReportChart.js";

const THEME = {text: "#111", grid: "#ccc", surface: "#fff"};
const chart = (isDark = false) => new ReportChart(THEME, isDark);

Deno.test('the rest of the pie is gray, the slices keep the order of the colours', () =>
{
	const configuration = chart().configure({type: "pie", labels: ["a", "b", "Others"], values: [6, 3, 1], has_others: true});
	const dataset       = configuration.data.datasets[0];

	assertEquals(dataset.backgroundColor, ["#257de0", "#f47230", "#8a939c"]);
	assertEquals(dataset.borderColor, "#fff");
	assertEquals(configuration.options.plugins.tooltip.callbacks.label({parsed: 3}), " 3 (30.0 %)");
});

Deno.test('a pie without a rest has no gray', () =>
{
	assertEquals(chart(true).configure({type: "pie", labels: ["a"], values: [6], has_others: false}).data.datasets[0].backgroundColor, ["#338ced"]);
});

Deno.test('only slices with enough room get their share', () =>
{
	const drawn   = [];
	const slice   = (x) => ({tooltipPosition: () => ({x, y: 0})});
	const context = {save() {}, restore() {}, strokeText() {}, fillText: (text, x) => drawn.push([text, x])};
	const plugin  = chart().configure({type: "pie", labels: ["a", "b", "c"], values: [90, 8, 2], has_others: false}).plugins[0];

	plugin.afterDatasetsDraw({ctx: context, getDatasetMeta: () => ({data: [slice(1), slice(2), slice(3)]}), getDataVisibility: (index) => index !== 1});

	assertEquals(drawn, [["90.0 %", 1]]);
});

Deno.test('nothing played is no division by zero', () => assertEquals(ReportChart.percent(0, [0, 0]), 0));

Deno.test('one series needs no legend, several ones do', () =>
{
	const bars  = chart().configure({type: "bar", labels: ["1"], series: [{label: "Plays", values: [3]}]});
	const lines = chart().configure({type: "line", labels: ["1", "2"], series: [{label: "CPU", values: [3, null]}, {label: "Disk", values: [5, 6]}], max: 100});

	assertEquals([bars.type, bars.options.plugins.legend.display, "max" in bars.options.scales.y], ["bar", false, false]);
	assertEquals([lines.options.plugins.legend.display, lines.options.scales.y.max], [true, 100]);
	assertEquals(lines.data.datasets.map((dataset) => dataset.borderColor), ["#257de0", "#f47230"]);
	assertEquals(lines.data.datasets[0].data, [3, null]);
});

Deno.test('the unit is in the tooltip and at the axis, counts have none', () =>
{
	const lines = chart().configure({type: "line", labels: ["1"], series: [{label: "CPU", values: [42]}], max: 100, unit: "%"}).options;
	const bars  = chart().configure({type: "bar", labels: ["1"], series: [{label: "Plays", values: [3]}]}).options;

	assertEquals(lines.plugins.tooltip.callbacks.label({dataset: {label: "CPU"}, formattedValue: "42"}), "CPU: 42 %");
	assertEquals(lines.scales.y.ticks.callback(20), "20 %");
	assertEquals([lines.plugins.tooltip.boxPadding, bars.plugins.tooltip.boxPadding], [6, 6]);
	assertEquals(["callbacks" in bars.plugins.tooltip, "callback" in bars.scales.y.ticks], [false, false]);
});
