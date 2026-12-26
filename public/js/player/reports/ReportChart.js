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

// the order keeps neighbours apart for the colour-blind, too: do not sort or extend it
const LIGHT  = ["#257de0", "#f47230", "#00b894", "#f2a600", "#ee7fac", "#008a17", "#6a4ce2", "#ec4647"];
const DARK   = ["#338ced", "#e76624", "#00a888", "#d28e05", "#e24d8b", "#0aac23", "#9887ef", "#eb6263"];
const OTHERS = "#8a939c";

/**
 * Makes the configuration for Chart.js from the data the page has at a canvas:
 * {type: "pie", labels, values, has_others} or {type: "bar"|"line", labels, series: [{label, values}], max, unit}.
 */
export class ReportChart
{
	#colors  = [];
	#text    = "";
	#grid    = "";
	#surface = "";

	/**
	 * @param {{text: string, grid: string, surface: string}} theme the colours of the page
	 * @param {boolean} isDark
	 */
	constructor(theme, isDark)
	{
		this.#colors  = isDark ? DARK : LIGHT;
		this.#text    = theme.text;
		this.#grid    = theme.grid;
		this.#surface = theme.surface;
	}

	configure(data)
	{
		return data.type === "pie" ? this.#configurePie(data) : this.#configureSeries(data);
	}

	static percent(value, values)
	{
		const total = values.reduce((sum, current) => sum + current, 0);

		return total === 0 ? 0 : 100 * value / total;
	}

	#configurePie(data)
	{
		const colors = data.values.map((value, index) => this.#colors[index] ?? OTHERS);
		if (data.has_others)
			colors[colors.length - 1] = OTHERS;

		return {
			type: "pie",
			data: {labels: data.labels, datasets: [{data: data.values, backgroundColor: colors, borderColor: this.#surface, borderWidth: 2}]},
			options: {
				maintainAspectRatio: false,
				plugins: {
					legend: {position: "right", labels: {color: this.#text, boxWidth: 12, boxHeight: 12}},
					tooltip: {callbacks: {label: (item) => " " + item.parsed + " (" + ReportChart.percent(item.parsed, data.values).toFixed(1) + " %)"}}
				}
			},
			plugins: [{id: "sliceLabels", afterDatasetsDraw: (chart) => this.#drawSliceLabels(chart, data.values)}]
		};
	}

	/**
	 * Only slices with enough room, the others have their share in the table.
	 */
	#drawSliceLabels(chart, values)
	{
		const context = chart.ctx;
		context.save();
		context.font         = "bold 12px sans-serif";
		context.textAlign    = "center";
		context.textBaseline = "middle";
		context.fillStyle    = "#fff";
		context.strokeStyle  = "rgba(0, 0, 0, 0.55)";
		context.lineWidth    = 3;
		chart.getDatasetMeta(0).data.forEach((slice, index) =>
		{
			const percent = ReportChart.percent(values[index], values);
			if (percent < 5 || !chart.getDataVisibility(index))
				return;

			const {x, y} = slice.tooltipPosition();
			context.strokeText(percent.toFixed(1) + " %", x, y);
			context.fillText(percent.toFixed(1) + " %", x, y);
		});
		context.restore();
	}

	#configureSeries(data)
	{
		const datasets = data.series.map((series, index) => ({
			label: series.label,
			data: series.values,
			backgroundColor: this.#colors[index],
			borderColor: this.#colors[index],
			...(data.type === "bar" ? {borderRadius: 4, maxBarThickness: 24} : {borderWidth: 2, pointRadius: data.labels.length === 1 ? 4 : 0, pointHitRadius: 8})
		}));

		return {
			type: data.type,
			data: {labels: data.labels, datasets},
			options: {
				maintainAspectRatio: false,
				interaction: {mode: "index", intersect: false},
				scales: {
					x: {grid: {display: false}, ticks: {color: this.#text, maxTicksLimit: 8, maxRotation: 0}},
					y: {beginAtZero: true, ...(data.max ? {max: data.max} : {}), grid: {color: this.#grid}, ticks: {color: this.#text, maxTicksLimit: 6, precision: 0, ...(data.unit ? {callback: (value) => value + " " + data.unit} : {})}}
				},
				plugins: {
					legend: {display: datasets.length > 1, labels: {color: this.#text, boxWidth: 12, boxHeight: 12}},
					tooltip: {boxPadding: 6, ...(data.unit ? {callbacks: {label: (item) => item.dataset.label + ": " + item.formattedValue + " " + data.unit}} : {})}
				}
			}
		};
	}
}
