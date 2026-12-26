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
import {createDom}    from "@support/dom.js";
import {EventEmitter} from "@js/core/EventEmitter.js";
import {DesignForm}   from "@js/system/design/DesignForm.js";

const row = (name, value) => `
	<div class="design-image" id="${name}">
		<input type="hidden" name="${name}" value="${value}"><img src="/stored/${name}.png" data-default="/images/logo.svg">
		<button class="choose-image"></button><button class="remove-image"></button>
	</div>`;

class FakeMediaSelector extends EventEmitter
{
	filter   = "";
	shownIn  = [];
	selected = [];

	async showSelector(element)
	{
		this.shownIn.push(element.id);
	}

	getSelectedMedia()
	{
		return this.selected;
	}
}

function createForm()
{
	const dom = createDom(`<form>
		<input type="color" name="accent_color" value="#c00000" data-default="#007a50"><button class="reset-colors"></button><input type="color" name="text_color" value="#112233">
		${row("logo", "keep")}${row("favicon", "")}
	</form>
	<dialog><button class="close-button"></button><section id="mediaSelectorInstance"></section><button class="apply-image"></button><button class="cancel-image"></button></dialog>`);
	const selector = new FakeMediaSelector();
	const dialog   = dom.document.querySelector("dialog");
	new DesignForm(dom.document.querySelector("form"), dialog, selector).init();

	return {
		selector, document: dom.document,
		click: async (css) => { dom.document.querySelector(css).dispatchEvent(new Event("click")); await new Promise(resolve => setTimeout(resolve, 0)); },
		state: (name) => { const element = dom.document.getElementById(name); return [element.querySelector("input").value, element.querySelector("img").getAttribute("src"), element.querySelector(".remove-image").hidden]; },
		isOpen: () => dialog.hasAttribute("open"),
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

Deno.test("the chosen image gets into the row whose button was clicked", async () =>
{
	using form = createForm();
	assertEquals([form.selector.filter, form.state("favicon")[2]], ["images", true]);

	await form.click("#favicon .choose-image");
	assertEquals([form.selector.shownIn, form.isOpen()], [["mediaSelectorInstance"], true]);

	form.selector.selected = [{id: "m1", src: "/media/m1.png"}];
	await form.click(".apply-image");

	assertEquals(form.state("favicon"), ["m1", "/media/m1.png", false]);
	assertEquals(form.state("logo"), ["keep", "/stored/logo.png", false]);
	assertEquals(form.isOpen(), false);
});

Deno.test("without a selection the dialog stays open, cancel changes nothing", async () =>
{
	using form = createForm();
	for (const button of [".cancel-image", ".close-button"])
	{
		await form.click("#logo .choose-image");
		await form.click(".apply-image");
		assertEquals(form.isOpen(), true);

		await form.click(button);
		assertEquals([form.isOpen(), form.state("logo")], [false, ["keep", "/stored/logo.png", false]]);
	}
});

Deno.test("a removed image shows the one of garlic-hub", async () =>
{
	using form = createForm();

	await form.click("#logo .remove-image");

	assertEquals(form.state("logo"), ["", "/images/logo.svg", true]);
});

Deno.test("the colors go back to the defaults", async () =>
{
	using form = createForm();

	await form.click(".reset-colors");

	assertEquals(form.document.querySelector("input[type=color]").value, "#007a50");
	assertEquals(form.document.querySelector("[name=text_color]").value, "#112233", "the text on the pictures of the players is no color of the pages");
});
