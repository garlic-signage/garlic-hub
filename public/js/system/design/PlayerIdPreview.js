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
 * The id of the player on the pictures of the players, before the form is sent. The measures are the ones of
 * App\Shared\Branding\PlaceholderImage, which creates the real pictures.
 */
export class PlayerIdPreview
{
	static #FLEX = {top: "flex-start", middle: "center", bottom: "flex-end", left: "flex-start", center: "center", right: "flex-end"};

	#form = null;

	constructor(form)
	{
		this.#form = form;
	}

	init()
	{
		for (const name of ["show_player_id", "text_position", "text_align", "text_color"])
			this.#field(name).addEventListener("input", () => this.#showAll());

		// the size of the text depends on the size of the picture: also after another one was chosen
		for (const image of this.#form.querySelectorAll(".player-preview img"))
			image.addEventListener("load", () => this.#show(image.parentElement));
		this.#showAll();
	}

	#field(name)
	{
		return this.#form.querySelector(`[name=${name}]`);
	}

	#showAll()
	{
		for (const preview of this.#form.querySelectorAll(".player-preview"))
			this.#show(preview);
	}

	#show(preview)
	{
		const image  = preview.querySelector("img");
		const area   = preview.querySelector(".player-preview-area");
		const box    = area.querySelector("span");
		const length = Math.min(image.clientWidth, image.clientHeight);
		const color  = this.#field("text_color").value;

		area.hidden               = !this.#field("show_player_id").checked;
		area.style.alignItems     = PlayerIdPreview.#FLEX[this.#field("text_position").value];
		area.style.justifyContent = PlayerIdPreview.#FLEX[this.#field("text_align").value];
		area.style.padding        = `${length * 0.05}px`;
		area.style.fontSize       = `${length * 0.074}px`;
		box.style.color           = color;
		box.style.backgroundColor = this.#isDark(color) ? "rgba(255, 255, 255, 0.6)" : "rgba(0, 0, 0, 0.6)";
	}

	/**
	 * True when white has more contrast to the color than black, like Color::textColor().
	 */
	#isDark(color)
	{
		const [red, green, blue] = [1, 3, 5].map(start =>
		{
			const value = parseInt(color.substring(start, start + 2), 16) / 255;
			return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
		});
		const luminance = 0.2126 * red + 0.7152 * green + 0.0722 * blue;

		return 1.05 / (luminance + 0.05) >= (luminance + 0.05) / 0.05;
	}
}
