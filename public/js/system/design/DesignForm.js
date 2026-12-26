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
 * The form of the design: the images come from the selector of the mediapool, the colors go back to the ones of
 * garlic-hub. Nothing is stored before the form is sent.
 */
export class DesignForm
{
	#form          = null;
	#dialog        = null;
	#mediaSelector = null;
	#row           = null; // the image which is chosen at the moment

	constructor(form, dialog, mediaSelector)
	{
		this.#form          = form;
		this.#dialog        = dialog;
		this.#mediaSelector = mediaSelector;
	}

	init()
	{
		this.#mediaSelector.filter = "images";

		for (const row of this.#form.querySelectorAll(".design-image"))
		{
			row.querySelector(".choose-image").addEventListener("click", () => this.#open(row));
			row.querySelector(".remove-image").addEventListener("click", () => this.#set(row, "", row.querySelector("img").dataset.default));
			this.#showRemoveButton(row);
		}
		this.#form.querySelector(".reset-colors").addEventListener("click", () => this.#resetColors());
		this.#dialog.querySelector(".apply-image").addEventListener("click", () => this.#apply());
		this.#dialog.querySelector(".cancel-image").addEventListener("click", () => this.#dialog.close());
		this.#dialog.querySelector(".close-button").addEventListener("click", () => this.#dialog.close());
	}

	async #open(row)
	{
		this.#row = row;
		await this.#mediaSelector.showSelector(this.#dialog.querySelector("#mediaSelectorInstance"));
		this.#dialog.showModal();
	}

	#apply()
	{
		const media = this.#mediaSelector.getSelectedMedia()[0];
		if (media === undefined)
			return;

		this.#set(this.#row, media.id, media.src);
		this.#dialog.close();
	}

	#set(row, value, url)
	{
		row.querySelector("input").value = value;
		row.querySelector("img").src     = url;
		this.#showRemoveButton(row);
	}

	#showRemoveButton(row)
	{
		row.querySelector(".remove-image").hidden = row.querySelector("input").value === "";
	}

	#resetColors()
	{
		for (const input of this.#form.querySelectorAll("input[type=color][data-default]"))
			input.value = input.dataset.default;
	}
}
