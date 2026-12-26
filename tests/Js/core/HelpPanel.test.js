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

const PAGE = `
	<button id="helpButton" aria-expanded="false"></button>
	<button class="tab-button active" data-tab="commands"></button>
	<button class="tab-button" data-tab="unknown"><i id="icon"></i></button>
	<aside id="helpPanel" data-topic="remote" hidden>
		<button class="close-button"></button>
		<h2 id="help-remote"></h2>
		<h3 id="help-remote-commands"></h3>
	</aside>`;

function createPage({topic = "remote", isStored = false} = {})
{
	const dom      = createDom(PAGE);
	const storage  = new MemoryStorage();
	const scrolled = [];
	const globals  = replaceGlobals({sessionStorage: storage});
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

	assertEquals([page.scrolled, page.current()], [["help-remote-commands"], ["help-remote-commands"]]);
});

Deno.test("a tab without a section shows the one of the page", () =>
{
	using page = createPage();
	page.button.click();
	page.openTab("unknown");
	page.document.getElementById("icon").click();

	assertEquals([page.scrolled, page.current()], [["help-remote-commands", "help-remote"], ["help-remote"]]);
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

	assertEquals(page.scrolled, ["help-remote-commands"]);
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

	assertEquals([page.panel.hidden, page.scrolled], [false, ["help-remote-commands"]]);
});
