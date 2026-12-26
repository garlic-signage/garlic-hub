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
import {assertEquals}    from "@std/assert";
import {createDom}       from "@support/dom.js";
import {PlayerIdPreview} from "@js/system/design/PlayerIdPreview.js";

function createPreview(checked = "checked")
{
	const dom = createDom(`<form>
		<div class="player-preview"><img src="/a.jpg"><div class="player-preview-area" hidden><span>ID: 4711</span></div></div>
		<input type="checkbox" name="show_player_id" ${checked}>
		<select name="text_position"><option value="top">t</option><option value="middle">m</option><option value="bottom" selected>b</option></select>
		<select name="text_align"><option value="left">l</option><option value="center" selected>c</option><option value="right">r</option></select>
		<input type="color" name="text_color" value="#03393a">
	</form>`);
	const form  = dom.document.querySelector("form");
	const image = form.querySelector("img");
	const area  = form.querySelector(".player-preview-area");
	const box   = area.querySelector("span");
	const size  = (width, height) =>
	{
		Object.defineProperty(image, "clientWidth", {value: width, configurable: true});
		Object.defineProperty(image, "clientHeight", {value: height, configurable: true});
	};
	size(320, 200);
	new PlayerIdPreview(form).init();

	return {
		area, box, image, size,
		change: (name, value) =>
		{
			const field = form.querySelector(`[name=${name}]`);
			if (typeof value === "boolean")
				field.checked = value;
			else if (field.tagName === "SELECT")
				field.querySelector(`option[value=${value}]`).selected = true;
			else
				field.value = value;
			field.dispatchEvent(new Event("input"));
		},
		place: () => [area.style.alignItems, area.style.justifyContent],
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

Deno.test("the box is only shown while the id is switched on", () =>
{
	using preview = createPreview("");
	assertEquals(preview.area.hidden, true);

	preview.change("show_player_id", true);
	assertEquals(preview.area.hidden, false);

	preview.change("show_player_id", false);
	assertEquals(preview.area.hidden, true);
});

Deno.test("the box moves to the chosen position", () =>
{
	using preview = createPreview();
	assertEquals(preview.place(), ["flex-end", "center"]);

	preview.change("text_position", "top");
	preview.change("text_align", "right");
	assertEquals(preview.place(), ["flex-start", "flex-end"]);

	preview.change("text_position", "middle");
	preview.change("text_align", "left");
	assertEquals(preview.place(), ["center", "flex-start"]);
});

Deno.test("the size follows the shorter side of the picture, also of a new one", () =>
{
	using preview = createPreview();
	assertEquals([parseFloat(preview.area.style.fontSize).toFixed(1), parseFloat(preview.area.style.padding).toFixed(1)], ["14.8", "10.0"]);

	preview.size(100, 200);
	preview.image.dispatchEvent(new Event("load"));
	assertEquals([parseFloat(preview.area.style.fontSize).toFixed(1), parseFloat(preview.area.style.padding).toFixed(1)], ["7.4", "5.0"]);
});

Deno.test("a dark text has a bright box, a bright text a dark one", () =>
{
	using preview = createPreview();
	for (const [color, background] of [["#03393a", "255"], ["#ffffff", "0"], ["#ffcc00", "0"], ["#0000ff", "255"]])
	{
		preview.change("text_color", color);
		assertEquals(preview.box.style.backgroundColor.match(/\d+/)[0], background, color);
	}
});
