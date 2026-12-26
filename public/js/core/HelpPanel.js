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
 * The online help beside the page. It opens at the section of the page and its open tab: help-<topic>-<tab>, else
 * help-<topic>, else at the top. The section is marked: the last ones can not scroll to the top. An open help stays open on the next page of the browser tab.
 */
export class HelpPanel
{
	static #STORAGE_KEY = "help_open";

	#panel  = null;
	#button = null;

	constructor(panel, button)
	{
		this.#panel  = panel;
		this.#button = button;
	}

	init()
	{
		this.#button.addEventListener("click", () => this.#toggle(this.#panel.hidden));
		this.#panel.querySelector(".close-button").addEventListener("click", () => this.#toggle(false));
		// the tab is active when the click arrives here
		document.addEventListener("click", (event) =>
		{
			if (!this.#panel.hidden && event.target.closest(".tab-button") !== null)
				this.#showSection();
		});

		if (sessionStorage.getItem(HelpPanel.#STORAGE_KEY) !== null)
			this.#toggle(true);
	}

	#toggle(isOpen)
	{
		this.#panel.hidden = !isOpen;
		this.#button.setAttribute("aria-expanded", String(isOpen));
		document.body.classList.toggle("has-help", isOpen);
		if (!isOpen)
		{
			sessionStorage.removeItem(HelpPanel.#STORAGE_KEY);
			return;
		}

		sessionStorage.setItem(HelpPanel.#STORAGE_KEY, "1");
		this.#showSection();
	}

	#showSection()
	{
		const topic   = "help-" + this.#panel.dataset.topic;
		const tab     = document.querySelector(".tab-button.active")?.dataset.tab;
		const section = document.getElementById(topic + "-" + tab) ?? document.getElementById(topic);
		this.#panel.querySelector(".current")?.classList.remove("current");
		if (section === null)
		{
			this.#panel.scrollTop = 0;
			return;
		}

		section.classList.add("current");
		section.scrollIntoView();
	}
}
