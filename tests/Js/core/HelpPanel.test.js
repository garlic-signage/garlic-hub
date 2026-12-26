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

import {assertEquals}                  from "@std/assert";
import {createDom}                     from "@support/dom.js";
import {MemoryStorage, replaceGlobals} from "@support/globals.js";
import {HelpPanel}                     from "@js/core/HelpPanel.js";

/**
 * linkedom sees the attributes below the target only together with childList.
 */
function createObserver(document)
{
	return class extends document.defaultView.MutationObserver
	{
		observe(target, options)
		{
			super.observe(target, {...options, childList: true});
		}
	};
}

const PAGE = `
	<button id="helpButton" aria-expanded="false"></button>
	<button class="tab-button active" data-tab="commands"></button>
	<button class="tab-button" data-tab="unknown"><i id="icon"></i></button>
	<aside id="helpPanel" data-topic="device-management" hidden>
		<button class="close-button"></button>
		<h2 id="help-device-management"></h2>
		<h3 id="help-device-management-commands"></h3>
		<h3 id="help-device-management-area"></h3>
		<h3 id="help-device-management-trigger"></h3>
		<h3 id="help-device-management-link"></h3>
	</aside>
	<dialog id="withHelp"><header><button class="close-button"></button></header><p data-help="trigger"></p></dialog>
	<dialog id="withTabs" data-help="trigger"><header><button class="close-button"></button></header><button class="tab-button active" data-tab="link"></button></dialog>
	<dialog id="withoutHelp" data-help="missing"><header><button class="close-button"></button></header></dialog>`;

function createPage({topic = "device-management", isStored = false} = {})
{
	const dom      = createDom(PAGE);
	const storage  = new MemoryStorage();
	const scrolled = [];
	const globals  = replaceGlobals({sessionStorage: storage, MutationObserver: createObserver(dom.document)});
	const panel    = dom.document.getElementById("helpPanel");
	const button   = dom.document.getElementById("helpButton");
	if (isStored)
		storage.setItem("help_open", "1");
	panel.dataset.topic = topic;
	panel.scrollTop     = 50;
	for (const section of panel.querySelectorAll("h2, h3"))
		section.scrollIntoView = () => scrolled.push(section.id);
	new HelpPanel(panel, button).init();

	return {
		document: dom.document, storage, scrolled, panel, button,
		current: () => [...panel.querySelectorAll(".current")].map(element => element.id),
		openTab: (name) =>
		{
			dom.document.querySelector(".tab-button.active").classList.remove("active");
			dom.document.querySelector(`[data-tab="${name}"]`).classList.add("active");
		},
		dialog: async (id) =>
		{
			const dialog = dom.document.getElementById(id);
			dialog.showModal();
			await new Promise(resolve => setTimeout(resolve)); // the observer comes after the script
			return dialog;
		},
		[Symbol.dispose]: () => { globals[Symbol.dispose](); dom[Symbol.dispose](); }
	};
}

Deno.test("the help is closed until the button is clicked", () =>
{
	using page = createPage();

	assertEquals([page.panel.hidden, page.scrolled], [true, []]);
	page.button.click();
	assertEquals([page.panel.hidden, page.button.getAttribute("aria-expanded"), page.document.body.classList.contains("has-help")], [false, "true", true]);
	assertEquals(page.storage.getItem("help_open"), "1");
});

Deno.test("it opens at the section of the open tab", () =>
{
	using page = createPage();
	page.button.click();

	assertEquals([page.scrolled, page.current()], [["help-device-management-commands"], ["help-device-management-commands"]]);
});

Deno.test("a tab without a section shows the one of the page", () =>
{
	using page = createPage();
	page.button.click();
	page.openTab("unknown");
	page.document.getElementById("icon").click();

	assertEquals([page.scrolled, page.current()], [["help-device-management-commands", "help-device-management"], ["help-device-management"]]);
});

Deno.test("a page without a section shows the top", () =>
{
	using page = createPage({topic: ""});
	page.button.click();

	assertEquals([page.panel.scrollTop, page.scrolled, page.current()], [0, [], []]);
});

Deno.test("a click on a tab does not open the help", () =>
{
	using page = createPage();
	page.document.getElementById("icon").click();

	assertEquals([page.panel.hidden, page.scrolled], [true, []]);
});

Deno.test("a click beside the tabs does not move the help", () =>
{
	using page = createPage();
	page.button.click();
	page.document.body.click();

	assertEquals(page.scrolled, ["help-device-management-commands"]);
});

for (const [name, selector] of [["the button", "#helpButton"], ["the cross", ".close-button"]])
{
	Deno.test(name + " closes the help", () =>
	{
		using page = createPage();
		page.button.click();
		page.document.querySelector(selector).click();

		assertEquals([page.panel.hidden, page.button.getAttribute("aria-expanded"), page.document.body.classList.contains("has-help")], [true, "false", false]);
		assertEquals(page.storage.getItem("help_open"), null);
	});
}

Deno.test("an open help is open on the next page, too", () =>
{
	using page = createPage({isStored: true});

	assertEquals([page.panel.hidden, page.scrolled], [false, ["help-device-management-commands"]]);
});

Deno.test("a part of the page with data-help comes before the page", () =>
{
	using page = createPage();
	page.openTab("unknown");
	page.document.getElementById("icon").dataset.help = "area";
	page.button.click();

	assertEquals(page.scrolled, ["help-device-management-area"]);
});

Deno.test("a dialog gets a button, and the help until it closes", async () =>
{
	using page   = createPage();
	const dialog = await page.dialog("withHelp");
	const button = dialog.querySelector(".help-button");

	assertEquals([button.id, button.nextElementSibling.className, page.panel.hidden], ["", "close-button", true]);
	button.click();
	assertEquals([page.panel.hidden, button.getAttribute("aria-expanded"), page.panel.parentNode.id, page.scrolled], [false, "true", "withHelp", ["help-device-management-trigger"]]);

	dialog.close();
	assertEquals([dialog.querySelectorAll(".help-button").length, page.panel.parentNode.tagName, page.current()], [0, "BODY", ["help-device-management-commands"]]);
});

Deno.test("an open help goes with the dialog to its open tab", async () =>
{
	using page = createPage();
	page.button.click();
	const dialog = await page.dialog("withTabs");

	assertEquals([page.panel.parentNode.id, page.current()], ["withTabs", ["help-device-management-link"]]);
	dialog.querySelector(".help-button").click();
	dialog.close();
	assertEquals([page.panel.hidden, page.scrolled], [true, ["help-device-management-commands", "help-device-management-link"]]);
});

Deno.test("a dialog without a section has no button, a second dialog does not take the help", async () =>
{
	using page  = createPage();
	const other = await page.dialog("withoutHelp");
	assertEquals([other.querySelectorAll(".help-button").length, page.panel.parentNode.tagName], [0, "BODY"]);

	await page.dialog("withHelp");
	const second = await page.dialog("withTabs");
	other.close();
	assertEquals([second.querySelectorAll(".help-button").length, page.panel.parentNode.id], [0, "withHelp"]);
});
