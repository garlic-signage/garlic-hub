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
import {assertEquals}      from "@std/assert";
import {createDom}         from "@support/dom.js";
import {EventEmitter}      from "@js/core/EventEmitter.js";
import {FirmwareSelection} from "@js/player/remote/FirmwareSelection.js";

const page = (id, name) => `
	<div id="firmwareSelection">
		<input type="hidden" name="firmware" value="${id}"><output>${name}</output>
		<button class="choose-firmware"></button><button class="remove-firmware"></button>
	</div>
	<dialog>
		<button class="close-button"></button>
		<section id="mediaSelectorInstance"></section>
		<button class="apply-firmware"></button><button class="cancel-firmware"></button>
	</dialog>`;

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

function createSelection(id = '', name = '')
{
	const dom       = createDom(page(id, name));
	const selector  = new FakeMediaSelector();
	const element   = dom.document.getElementById('firmwareSelection');
	const dialog    = dom.document.querySelector('dialog');
	new FirmwareSelection(element, dialog, selector).init();

	return {
		selector, dialog, document: dom.document,
		click: async (css) => { dom.document.querySelector(css).dispatchEvent(new Event('click')); await new Promise(resolve => setTimeout(resolve, 0)); },
		state: () => [element.querySelector('input').value, element.querySelector('output').textContent, element.querySelector('.remove-firmware').hidden],
		isOpen: () => dialog.hasAttribute('open'),
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

Deno.test('the button opens the selector with the firmware of the mediapool', async () =>
{
	using selection = createSelection();
	assertEquals([selection.selector.filter, selection.isOpen()], ['firmware', false]);

	await selection.click('.choose-firmware');

	assertEquals([selection.selector.shownIn, selection.isOpen()], [['mediaSelectorInstance'], true]);
});

Deno.test('the chosen file gets into the form and the dialog closes', async () =>
{
	using selection = createSelection();
	assertEquals(selection.state(), ['', '', true]);
	await selection.click('.choose-firmware');
	selection.selector.selected = [{id: 'fw', mediaName: 'xmp.pkg', fileName: 'abc.pkg'}];

	await selection.click('.apply-firmware');

	assertEquals(selection.state(), ['fw', 'xmp.pkg', false]);
	assertEquals(selection.isOpen(), false);
});

Deno.test('without a chosen file the dialog stays and the form is as before', async () =>
{
	using selection = createSelection('old', 'old.apk');
	await selection.click('.choose-firmware');

	await selection.click('.apply-firmware');

	assertEquals(selection.state(), ['old', 'old.apk', false]);
	assertEquals(selection.isOpen(), true);
});

for (const button of ['.cancel-firmware', '.close-button'])
{
	Deno.test(`${button} closes the dialog and keeps the firmware`, async () =>
	{
		using selection = createSelection('old', 'old.apk');
		await selection.click('.choose-firmware');
		selection.selector.selected = [{id: 'fw', mediaName: 'xmp.pkg'}];

		await selection.click(button);

		assertEquals(selection.state(), ['old', 'old.apk', false]);
		assertEquals(selection.isOpen(), false);
	});
}

Deno.test('the firmware can be removed', async () =>
{
	using selection = createSelection('old', 'old.apk');

	await selection.click('.remove-firmware');

	assertEquals(selection.state(), ['', '', true]);
});

Deno.test('the files of a directory show their names', () =>
{
	using selection = createSelection();
	selection.document.getElementById('mediaSelectorInstance').innerHTML =
		'<article class="media-item" data-media-name="a.pkg"><p class="media-filename"></p></article><article class="media-item" data-media-name="b.zip"><p class="media-filename"></p></article>';

	selection.selector.emit('mediapool:selector:loaded', {nodeId: 6});

	assertEquals([...selection.document.querySelectorAll('.media-filename')].map(name => name.textContent), ['a.pkg', 'b.zip']);
});
