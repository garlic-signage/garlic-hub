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
 * The online help beside the page. It opens at the section of the open tab, else of the part of the page with
 * data-help, else of the page, else at the top (see docs/online-help.md). The section is marked: the last ones can not
 * scroll to the top. An open help stays open on the next page of the browser tab.
 *
 * Nothing outside of a modal dialog can be clicked: a dialog with a section gets its own button, and the panel moves
 * into the dialog until it closes.
 */
export class HelpPanel
{
	static #STORAGE_KEY = "help_open";

	#panel        = null;
	#button       = null;
	#dialog       = null;
	#dialogButton = null;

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

		// a dialog tells nobody that it opens
		new MutationObserver((mutations) =>
		{
			for (const {target} of mutations)
			{
				if (target.tagName === "DIALOG" && target.hasAttribute("open"))
					this.#enterDialog(target);
			}
		}).observe(document.body, {attributes: true, attributeFilter: ["open"], subtree: true});

		if (sessionStorage.getItem(HelpPanel.#STORAGE_KEY) !== null)
			this.#toggle(true);
	}

	#enterDialog(dialog)
	{
		if (this.#dialog !== null || this.#findSection(dialog) === null)
			return;

		this.#dialog       = dialog;
		this.#dialogButton = this.#button.cloneNode(true);
		this.#dialogButton.removeAttribute("id");
		this.#dialogButton.classList.add("help-button");
		this.#dialogButton.addEventListener("click", () => this.#toggle(this.#panel.hidden));
		dialog.querySelector("header .close-button").before(this.#dialogButton);
		dialog.append(this.#panel);
		// also for a dialog which removed itself with "close": the panel comes back out of it
		dialog.addEventListener("close", () => this.#leaveDialog(), {once: true});
		if (!this.#panel.hidden)
			this.#showSection();
	}

	#leaveDialog()
	{
		this.#dialogButton.remove();
		this.#dialog       = null;
		this.#dialogButton = null;
		document.body.append(this.#panel);
		if (!this.#panel.hidden)
			this.#showSection();
	}

	#toggle(isOpen)
	{
		this.#panel.hidden = !isOpen;
		this.#button.setAttribute("aria-expanded", String(isOpen));
		this.#dialogButton?.setAttribute("aria-expanded", String(isOpen));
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
		const section = this.#findSection(this.#dialog);
		this.#panel.querySelector(".current")?.classList.remove("current");
		if (section === null)
		{
			this.#panel.scrollTop = 0;
			return;
		}

		section.classList.add("current");
		section.scrollIntoView();
	}

	/**
	 * @param {HTMLElement|null} dialog null for the page: the tabs of its closed dialogs do not count
	 */
	#findSection(dialog)
	{
		const own   = (selector) => [...(dialog ?? document).querySelectorAll(selector)].find(element => element.closest("dialog") === dialog);
		const topic = this.#panel.dataset.topic;
		const names = [own(".tab-button.active")?.dataset.tab, dialog?.dataset.help ?? own("[data-help]")?.dataset.help];
		const ids   = names.filter(name => name !== undefined).map(name => (topic === "" ? "help-" : "help-" + topic + "-") + name);
		if (dialog === null)
			ids.push("help-" + topic);

		return ids.map(id => document.getElementById(id)).find(section => section !== null) ?? null;
	}
}
