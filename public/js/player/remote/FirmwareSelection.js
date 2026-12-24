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

/**
 * The firmware of the commands: chosen in the selector of the mediapool, stored with the form.
 */
export class FirmwareSelection
{
	#element       = null;
	#dialog        = null;
	#mediaSelector = null;

	constructor(element, dialog, mediaSelector)
	{
		this.#element       = element;
		this.#dialog        = dialog;
		this.#mediaSelector = mediaSelector;
	}

	init()
	{
		this.#mediaSelector.filter = "firmware";
		this.#mediaSelector.on("mediapool:selector:loaded", () => this.#showNames());

		this.#element.querySelector(".choose-firmware").addEventListener("click", () => this.#open());
		this.#element.querySelector(".remove-firmware").addEventListener("click", () => this.#set("", ""));
		this.#dialog.querySelector(".apply-firmware").addEventListener("click", () => this.#apply());
		this.#dialog.querySelector(".cancel-firmware").addEventListener("click", () => this.#dialog.close());
		this.#dialog.querySelector(".close-button").addEventListener("click", () => this.#dialog.close());

		this.#showRemoveButton();
	}

	async #open()
	{
		await this.#mediaSelector.showSelector(this.#dialog.querySelector("#mediaSelectorInstance"));
		this.#dialog.showModal();
	}

	#apply()
	{
		const media = this.#mediaSelector.getSelectedMedia()[0];
		if (media === undefined)
			return;

		this.#set(media.id, media.mediaName);
		this.#dialog.close();
	}

	#set(mediaId, name)
	{
		this.#element.querySelector("input[name=firmware]").value = mediaId;
		this.#element.querySelector("output").textContent = name;
		this.#showRemoveButton();
	}

	#showRemoveButton()
	{
		this.#element.querySelector(".remove-firmware").hidden = this.#element.querySelector("input[name=firmware]").value === "";
	}

	/**
	 * All packages have the same picture: only the name tells them apart.
	 */
	#showNames()
	{
		for (const item of this.#dialog.querySelectorAll(".media-item"))
			item.querySelector(".media-filename").textContent = item.dataset.mediaName;
	}
}
