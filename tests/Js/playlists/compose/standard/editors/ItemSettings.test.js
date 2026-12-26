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
import {FakeFetchClient}     from "@support/FakeFetchClient.js";
import {ItemSettings}        from "@js/playlists/compose/standard/editors/ItemSettings.js";
import {ItemSettingsFactory} from "@js/playlists/compose/standard/editors/ItemSettingsFactory.js";
import {ItemSettingsForm}    from "@js/playlists/compose/standard/editors/ItemSettingsForm.js";
import {ItemSettingsService} from "@js/playlists/compose/standard/editors/ItemSettingsService.js";

const EXPORT_BUTTON = `<button id="playerExport" data-release="0"><span class="label"></span></button>`;
const EDITOR = {success: true, html: '<input id="item_disabled">', data: {item_id: 42, item_name: 'Lobby'}};
const SAVED  = {flags: 1, properties: '', playlist_metrics: {duration: 5}};

class FakeEditDialog
{
	calls = [];
	save  = null;

	setTitle(title)          { this.calls.push(['setTitle', title]); }
	setId(id)                { this.calls.push(['setId', id]); }
	setContent(content)      { this.calls.push(['setContent', content]); }
	setErrorMessage(message) { this.calls.push(['setErrorMessage', message]); }
	openDialog()             { this.calls.push(['openDialog']); }
	closeDialog()            { this.calls.push(['closeDialog']); }
	onCancel()               { this.calls.push(['onCancel']); }
	onSave(callback)         { this.calls.push(['onSave']); this.save = callback; }
}

async function openEditor(answer)
{
	const calls   = [];
	const dialog  = new FakeEditDialog();
	const service = {
		fetchEditor: async (id)       => { calls.push(['fetchEditor', id]); return EDITOR; },
		store:       async (id, data) => { calls.push(['store', id, data]); return answer; }
	};
	const editor  = new ItemSettings(dialog, {init: () => calls.push(['init']), collectValues: () => ({disabled: true})}, service);
	const saved   = [];
	assertEquals(await editor.fetch(42), EDITOR);
	editor.initDialog((data) => saved.push(data));

	return {calls, dialog, saved};
}

Deno.test('the dialog shows the settings of the item', async () =>
{
	using _dom = createDom(EXPORT_BUTTON);

	const {dialog} = await openEditor({success: true});

	assertEquals(dialog.calls, [['setTitle', 'Lobby'], ['setId', 42], ['setContent', EDITOR.html], ['onSave'], ['onCancel'], ['openDialog']]);
});

Deno.test('the settings are saved, the item is told and the export is due', async () =>
{
	using dom = createDom(EXPORT_BUTTON);
	const {calls, dialog, saved} = await openEditor({success: true, data: SAVED});
	const event = new Event('submit', {cancelable: true});

	await dialog.save(event);

	assertEquals(event.defaultPrevented, true);
	assertEquals(calls, [['fetchEditor', 42], ['init'], ['store', 42, {disabled: true}]]);
	assertEquals(dialog.calls.at(-1), ['closeDialog']);
	assertEquals(saved, [SAVED]);
	assertEquals(dom.document.getElementById('playerExport').classList.contains('notify-save'), true);
});

Deno.test('a refused save shows the error and keeps the dialog open', async () =>
{
	using dom = createDom(EXPORT_BUTTON);
	const {dialog, saved} = await openEditor({success: false, error_message: 'Time limit'});

	await dialog.save(new Event('submit', {cancelable: true}));

	assertEquals(dialog.calls.at(-1), ['setErrorMessage', 'Time limit']);
	assertEquals(dialog.calls.some(call => call[0] === 'closeDialog'), false);
	assertEquals(saved, []);
	assertEquals(dom.document.getElementById('playerExport').classList.contains('notify-save'), false);
});

Deno.test('the form sends all its fields', () =>
{
	using _dom = createDom(`<input type="checkbox" id="item_disabled" checked><input type="checkbox" id="item_locked"><input type="checkbox" id="item_loggable" checked>
		<select id="item_fit"><option value="fill">1</option><option value="meet" selected>2</option></select>
		<select id="item_media_align"><option value="center" selected>1</option></select>`);

	assertEquals(new ItemSettingsForm().collectValues(), {disabled: true, locked: false, loggable: true, fit: 'meet', media_align: 'center'});
});

Deno.test('the transition is sent with its duration, a cut has none', () =>
{
	using dom = createDom(`<input type="checkbox" id="item_disabled"><select id="item_transition"><option value="none">1</option><option value="fade" selected>2</option></select>
		<input type="number" id="item_transition_duration" value="1.5">`);
	const form     = new ItemSettingsForm();
	const select   = dom.document.getElementById('item_transition');
	const duration = dom.document.getElementById('item_transition_duration');

	form.init();
	assertEquals([form.collectValues(), duration.disabled], [{disabled: false, transition: 'fade', transition_duration: 1.5}, false]);

	select.value = 'none';
	select.dispatchEvent(new Event('change'));
	assertEquals(duration.disabled, true);
});

Deno.test('a field which is not in the form is not sent', () =>
{
	using _dom = createDom(`<input type="checkbox" id="item_disabled">`);

	new ItemSettingsForm().init();
	assertEquals(new ItemSettingsForm().collectValues(), {disabled: false});
});

Deno.test('the service loads and stores the settings of the item', async () =>
{
	using _dom    = createDom('<meta name="csrf-token" content="the-token">');
	const client  = new FakeFetchClient({success: true});
	const service = new ItemSettingsService(client);

	await service.fetchEditor(42);
	await service.store(42, {disabled: true});

	assertEquals(client.requests.map(({url, options}) => [url, options.method]), [['/async/playlists/item/settings/42', 'GET'], ['/async/playlists/item/settings', 'PATCH']]);
	assertEquals(JSON.parse(client.requests[1].options.body), {disabled: true, item_id: 42, csrf_token: 'the-token'});
});

Deno.test('the factory builds an editor on the dialog of the page', () =>
{
	using _dom = createDom(`<dialog id="editItemDialog"><button value="cancel"></button></dialog>`);

	assertEquals(new ItemSettingsFactory().create() instanceof ItemSettings, true);
});
