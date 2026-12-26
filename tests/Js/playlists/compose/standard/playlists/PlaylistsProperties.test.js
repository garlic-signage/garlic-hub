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


import {assertEquals}        from "@std/assert";
import {createDom}           from "@support/dom.js";
import {replaceGlobals}      from "@support/globals.js";
import {PlaylistsProperties} from "@js/playlists/compose/standard/playlists/PlaylistsProperties.js";

// the properties of templates/playlists/compose.mustache
function page(release = '0')
{
	return `
	<strong id="playlistDuration">00:00:00</strong>
	<strong id="totalItems">0</strong>
	<strong id="totalFilesize">0 MB</strong>
	<button id="playlistSettings"></button>
	<dialog id="playlistSettingsDialog">
		<button type="button" id="closePlaylistSettings"></button>
		<form id="playlistSettingsForm">
			<p id="playlistSettingsError" hidden></p>
			<input type="checkbox" value="1" id="toggleShuffle">
			<select id="shufflePicking"></select>
			<select id="fillDefault"><option value=""></option><option value="freeze"></option><option value="transition"></option></select>
			<select id="transition"><option value=""></option><option value="none"></option><option value="fade"></option></select>
			<input type="number" id="transitionDuration">
			<button type="button" id="cancelPlaylistSettings"></button>
		</form>
	</dialog>
	<strong id="releaseWaiting" hidden></strong>
	<button id="playerExport" data-release="${release}"><span class="label">Export</span></button>`;
}

// the texts of the page: the static methods take the global lang of the page, display() the one of the constructor
const LANG = {picking_all: 'All', release_requested: 'Release requested', released: 'Released', request_release: 'Request release'};

const METRICS = {duration: 125, count_items: 3, filesize: 1536};

/**
 * Answers every request with the result set for it, an Error fails.
 */
class FakePlaylistsService
{
	calls   = [];
	answers = {};

	#answer(name, ...args)
	{
		this.calls.push([name, ...args]);
		const answer = this.answers[name] ?? {success: true, playlist_metrics: METRICS};
		return answer instanceof Error ? Promise.reject(answer) : Promise.resolve(answer);
	}

	storeSettings(playlistId, settings)        { return this.#answer('storeSettings', playlistId, settings); }
	export(playlistId)                         { return this.#answer('export', playlistId); }
	requestRelease(playlistId)                 { return this.#answer('requestRelease', playlistId); }
}

function createPage(release = '0')
{
	const dom      = createDom(page(release));
	const globals  = replaceGlobals({lang: LANG});
	const document = dom.document;
	const service  = new FakePlaylistsService();
	// the browser takes a number as innerHTML, linkedom only a text
	for (const id of ['playlistDuration', 'totalItems', 'totalFilesize'])
		textAsInnerHtml(document.getElementById(id));
	const errors   = [];
	const properties = new PlaylistsProperties(service, {showError: (message) => errors.push(message)}, LANG);

	return {
		document, service, errors, properties,
		shuffle: document.getElementById('toggleShuffle'),
		picking: document.getElementById('shufflePicking'),
		exportButton: document.getElementById('playerExport'),
		[Symbol.dispose]: () => { globals[Symbol.dispose](); dom[Symbol.dispose](); }
	};
}

function textAsInnerHtml(element)
{
	const property = findProperty(element, 'innerHTML');
	Object.defineProperty(element, 'innerHTML', {
		get() { return property.get.call(this); },
		set(value) { property.set.call(this, String(value)); }
	});
}

function findProperty(object, name)
{
	for (let prototype = Object.getPrototypeOf(object); prototype !== null; prototype = Object.getPrototypeOf(prototype))
	{
		const property = Object.getOwnPropertyDescriptor(prototype, name);
		if (property !== undefined)
			return property;
	}
	return undefined;
}

function text(page, id)
{
	return page.document.getElementById(id).innerHTML;
}

function options(page)
{
	return [...page.picking.querySelectorAll('option')].map(option => [option.value, option.textContent, option.selected === true]);
}

function isNotified(page)
{
	return page.exportButton.classList.contains('notify-save');
}

function label(page)
{
	return page.exportButton.querySelector('.label').textContent;
}

function isWaiting(page)
{
	return !page.document.getElementById('releaseWaiting').hidden;
}

async function click(element, type = 'click')
{
	element.dispatchEvent(new Event(type));
	await new Promise(resolve => setTimeout(resolve, 0));
}

function playlist(changes = {})
{
	return {shuffle: 0, shuffle_picking: 0, fill_default: '', transition: '', transition_duration: 1, export_time: '2026-11-10 10:00:00', last_update: '2026-11-10 09:00:00', release_status: '', ...changes};
}

Deno.test('the metrics show duration, number of items and size', () =>
{
	using page = createPage();

	page.properties.display(METRICS);

	assertEquals([text(page, 'playlistDuration'), text(page, 'totalItems'), text(page, 'totalFilesize')], ['00:02:05', '3', '1.50 KB']);
});

/**
 * The page with a loaded playlist and the open dialog.
 */
async function openSettings(page, changes = {}, metrics = METRICS)
{
	// linkedom has no modal dialogs
	page.dialog = page.document.getElementById('playlistSettingsDialog');
	page.dialog.showModal = () => page.dialog.setAttribute('open', '');
	page.dialog.close     = () => page.dialog.removeAttribute('open');
	page.fill  = page.document.getElementById('fillDefault');
	page.transition = page.document.getElementById('transition');
	page.duration   = page.document.getElementById('transitionDuration');
	page.gear  = page.document.getElementById('playlistSettings');
	page.error = page.document.getElementById('playlistSettingsError');
	page.properties.setOptions(playlist(changes));
	page.properties.display(metrics);
	page.properties.init(7);
	await click(page.gear);
}

const isOpen = (page) => page.dialog.hasAttribute('open');
const save   = (page) => click(page.document.getElementById('playlistSettingsForm'), 'submit');

Deno.test('the dialog shows the stored settings', async () =>
{
	using page = createPage();
	await openSettings(page, {shuffle: 1, shuffle_picking: 2, fill_default: 'freeze'});

	assertEquals([isOpen(page), page.shuffle.checked, page.picking.disabled, page.picking.value, page.fill.value], [true, true, false, '2', 'freeze']);
	assertEquals(options(page).map(([value, text]) => [value, text]), [['1', '1'], ['2', '2'], ['0', 'All']]);
	assertEquals(page.gear.classList.contains('icon-values-setted'), true);
});

Deno.test('without shuffle the picking is disabled until the shuffle is checked', async () =>
{
	using page = createPage();
	await openSettings(page);
	assertEquals([page.picking.disabled, page.picking.value, page.gear.classList.contains('icon-values-setted')], [true, '0', false]);

	page.shuffle.checked = true;
	await click(page.shuffle, 'change');
	assertEquals([page.picking.disabled, page.service.calls], [false, []]);
});

Deno.test('a picking of all items or more is all', async () =>
{
	for (const picking of [3, 5])
	{
		using page = createPage();
		await openSettings(page, {shuffle: 1, shuffle_picking: picking});
		assertEquals(page.picking.value, '0');
	}
	using page = createPage();
	await openSettings(page, {shuffle: 1, shuffle_picking: 1}, {...METRICS, count_items: 0});
	assertEquals(options(page).map(([value]) => value), ['0']);
});

Deno.test('the settings are saved together, close the dialog and ask for the export', async () =>
{
	using page = createPage();
	page.service.answers.storeSettings = {success: true, playlist_metrics: {...METRICS, duration: 60}};
	await openSettings(page);
	page.shuffle.checked = true;
	page.picking.value   = '2';
	page.fill.value      = 'transition';
	page.transition.value = 'fade';
	page.duration.value   = '1.5';
	assertEquals(isNotified(page), false);

	await save(page);

	assertEquals(page.service.calls, [['storeSettings', 7, {shuffle: 1, shuffle_picking: 2, fill_default: 'transition', transition: 'fade', transition_duration: 1.5}]]);
	assertEquals([isOpen(page), isNotified(page), text(page, 'playlistDuration'), page.gear.classList.contains('icon-values-setted')], [false, true, '00:01:00', true]);
	await click(page.gear);
	assertEquals([page.shuffle.checked, page.picking.value, page.fill.value, page.transition.value, page.duration.value], [true, '2', 'transition', 'fade', '1.5']);
});

Deno.test('only a transition has a duration, and it colours the gear', async () =>
{
	using page = createPage();
	await openSettings(page, {transition: 'fade', transition_duration: 2.5});
	assertEquals([page.transition.value, page.duration.value, page.duration.disabled, page.gear.classList.contains('icon-values-setted')], ['fade', '2.5', false, true]);

	for (const [type, disabled] of [['none', true], ['fade', false], ['', true]])
	{
		page.transition.value = type;
		await click(page.transition, 'change');
		assertEquals(page.duration.disabled, disabled, type);
	}
});

Deno.test('cancel and close save nothing, the next time the stored settings are there', async () =>
{
	for (const id of ['cancelPlaylistSettings', 'closePlaylistSettings'])
	{
		using page = createPage();
		await openSettings(page);
		page.shuffle.checked = true;
		page.fill.value      = 'freeze';

		await click(page.document.getElementById(id));
		assertEquals([isOpen(page), page.service.calls, isNotified(page)], [false, [], false]);

		await click(page.gear);
		assertEquals([page.shuffle.checked, page.fill.value], [false, '']);
	}
});

Deno.test('an error stays in the open dialog', async () =>
{
	for (const answer of [{success: false, error_message: 'Not allowed'}, new Error('Not allowed')])
	{
		using page = createPage();
		page.service.answers.storeSettings = answer;
		await openSettings(page);

		await save(page);
		assertEquals([isOpen(page), page.error.textContent, page.error.hidden, page.errors, isNotified(page)], [true, 'Not allowed', false, [], false]);

		await click(page.gear);
		assertEquals([page.error.textContent, page.error.hidden], ['', true]);
	}
});

Deno.test('a playlist changed after the last export asks for the export', () =>
{
	{
		using page = createPage();
		page.properties.setOptions(playlist({export_time: '2026-11-10 08:00:00'}));
		assertEquals(isNotified(page), true);
	}
	{
		using page = createPage();
		page.properties.setOptions(playlist());
		assertEquals(isNotified(page), false);
	}
	{
		using page = createPage();
		page.properties.setOptions(playlist({export_time: '2026-11-10 09:00:00'}));
		assertEquals(isNotified(page), false, 'exported at the time of the change');
	}
});

Deno.test('while the release is on the button shows the state of the release', () =>
{
	const cases = [
		['ready', true, 'Release requested', false, true],
		['released', true, 'Released', false, false],
		['', false, 'Request release', true, false],
	];

	for (const [status, disabled, text, notified, waiting] of cases)
	{
		using page = createPage('1');

		page.properties.setOptions(playlist({release_status: status}));

		assertEquals([page.exportButton.disabled, label(page), isNotified(page), isWaiting(page)], [disabled, text, notified, waiting], status);
	}
});

Deno.test('a change while the release waits asks for it again and ends the waiting', () =>
{
	using page = createPage('1');
	page.properties.setOptions(playlist({release_status: 'ready'}));

	PlaylistsProperties.notifySave();

	assertEquals([page.exportButton.disabled, label(page), isNotified(page), isWaiting(page)], [false, 'Request release', true, false]);
});

Deno.test('a change without release only asks for the export', () =>
{
	using page = createPage();

	PlaylistsProperties.notifySave();

	assertEquals([isNotified(page), label(page), page.exportButton.disabled], [true, 'Export', false]);

	PlaylistsProperties.removeSave();
	assertEquals(isNotified(page), false);
});

Deno.test('the export removes the hint to export', async () =>
{
	using page = createPage();
	page.properties.init(7);
	PlaylistsProperties.notifySave();

	await click(page.exportButton);

	assertEquals(page.service.calls, [['export', 7]]);
	assertEquals(isNotified(page), false);
});

Deno.test('an export of the admin ends the waiting for the release', async () =>
{
	using page = createPage();
	page.properties.init(7);
	page.properties.setOptions(playlist({release_status: 'ready'}));
	assertEquals(isWaiting(page), true);

	await click(page.exportButton);

	assertEquals(isWaiting(page), false);
});

Deno.test('a failed export keeps the hint and shows the error', async () =>
{
	using page = createPage();
	page.service.answers.export = {success: false, error_message: 'Player offline'};
	page.properties.init(7);
	PlaylistsProperties.notifySave();

	await click(page.exportButton);

	assertEquals(page.errors, ['Player offline']);
	assertEquals(isNotified(page), true);
});

Deno.test('while the release is on the button asks for the release instead of the export', async () =>
{
	using page = createPage('1');
	page.properties.init(7);
	PlaylistsProperties.notifySave();

	await click(page.exportButton);

	assertEquals(page.service.calls, [['requestRelease', 7]]);
	assertEquals([page.exportButton.disabled, label(page), isNotified(page)], [true, 'Release requested', false]);
});

Deno.test('a release which could not be requested stays to be asked for', async () =>
{
	using page = createPage('1');
	page.service.answers.requestRelease = {success: false, error_message: 'Not allowed'};
	page.properties.init(7);
	PlaylistsProperties.notifySave();

	await click(page.exportButton);

	assertEquals(page.errors, ['Not allowed']);
	assertEquals([page.exportButton.disabled, label(page), isNotified(page)], [false, 'Request release', true]);
});

Deno.test('the multizone editor has only the export button and saves before', async () =>
{
	for (const saved of [true, false])
	{
		using dom     = createDom('<button id="playerExport" data-release="0"><span class="label">Export</span></button>');
		using globals = replaceGlobals({lang: LANG});
		const service = new FakePlaylistsService();
		const button  = dom.document.getElementById('playerExport');
		new PlaylistsProperties(service, {showError: () => {}}, LANG).initExport(4, async () => saved);
		PlaylistsProperties.showExportState(playlist({export_time: '0000-00-00 00:00:00'}));
		assertEquals(button.classList.contains('notify-save'), true);

		button.dispatchEvent(new Event('click'));
		await new Promise(resolve => setTimeout(resolve, 0));

		assertEquals(service.calls, saved ? [['export', 4]] : []);
		assertEquals(button.classList.contains('notify-save'), !saved);
	}
});
