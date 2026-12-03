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

import {assertEquals}    from "@std/assert";
import {createDom}       from "@support/dom.js";
import {MediaEditDialog} from "@js/mediapool/media/MediaEditDialog.js";

// the dialog of templates/mediapool/overview.mustache, two media and a stream of the list
const PAGE = `
	<dialog id="editMediaDialog">
		<button id="closeEditMediaDialog"></button>
		<form method="dialog">
			<input type="text" id="editFilename">
			<textarea id="editDescription"></textarea>
			<input type="text" id="editTags">
			<fieldset id="editStreamFieldset" hidden>
				<input type="url" id="editStreamUrl">
				<input type="checkbox" id="editStreamUseAuth">
				<fieldset id="editStreamAuthFieldset">
					<input type="text" id="editStreamUsername">
					<input type="password" id="editStreamPassword">
				</fieldset>
			</fieldset>
			<button id="submitEditMedia" type="submit"></button>
		</form>
	</dialog>
	<article class="media-item" data-media-id="abc">
		<img data-title="Lobby" data-description="The lobby" data-tags=" Lobby ,hall,, ">
		<span class="media-filename">Lobby</span>
	</article>
	<article class="media-item" data-media-id="def">
		<img data-title="Canteen">
		<span class="media-filename">Canteen</span>
	</article>
	<article class="media-item" data-media-id="cam">
		<img data-title="Camera" data-stream-url="rtsp://cam.example.com/1" data-stream-use-auth="true">
		<span class="media-filename">Camera</span>
	</article>`;

class FakeMediaService
{
	edits   = [];
	streams = [];
	error   = null;

	editMedia(mediaId, filename, description, tags, stream = null)
	{
		this.streams.push(stream);
		this.edits.push([mediaId, filename, description, tags]);
		return this.error === null ? Promise.resolve({success: true}) : Promise.reject(this.error);
	}
}

function createEditDialog()
{
	const dom          = createDom(PAGE);
	const document     = dom.document;
	const mediaService = new FakeMediaService();
	const errors       = [];

	return {
		document, mediaService, errors,
		dialog:      document.getElementById('editMediaDialog'),
		filename:    document.getElementById('editFilename'),
		description: document.getElementById('editDescription'),
		tags:        document.getElementById('editTags'),
		medium:      (mediaId) => document.querySelector(`[data-media-id="${mediaId}"]`),
		editDialog:  new MediaEditDialog(mediaService, {showError: (message) => errors.push(message)}),
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

function fields(page)
{
	return [page.filename.value, page.description.value, page.tags.value];
}

/**
 * @return {Event} the click, its default would submit the form and close the dialog
 */
async function save(page)
{
	const click = new Event('click', {cancelable: true});
	page.document.getElementById('submitEditMedia').dispatchEvent(click);
	await new Promise(resolve => setTimeout(resolve, 0));
	return click;
}

function stored(page, mediaId)
{
	const img = page.medium(mediaId).querySelector('img');
	return [
		page.medium(mediaId).querySelector('.media-filename').textContent,
		img.getAttribute('data-title'), img.getAttribute('data-description'), img.getAttribute('data-tags')
	];
}

Deno.test('the dialog starts with the name, the description and the cleaned tags of the medium', () =>
{
	using page = createEditDialog();

	page.editDialog.show(page.medium('abc'));

	assertEquals(fields(page), ['Lobby', 'The lobby', 'Lobby, hall']);
	assertEquals(page.dialog.hasAttribute('open'), true);
});

Deno.test('a medium without description and tags starts with empty fields', () =>
{
	using page = createEditDialog();

	page.editDialog.show(page.medium('def'));

	assertEquals(fields(page), ['Canteen', '', '']);
});

Deno.test('a suggestion adds its description and only the new tags', () =>
{
	using page = createEditDialog();

	page.editDialog.show(page.medium('abc'), {description: 'A bright hall', tags: ['HALL', 'screen', 'lobby', 'reception']});

	assertEquals(fields(page), ['Lobby', 'The lobby\nA bright hall', 'Lobby, hall, screen, reception']);
});

Deno.test('a suggestion for a medium without description and tags fills them', () =>
{
	using page = createEditDialog();

	page.editDialog.show(page.medium('def'), {description: 'A canteen', tags: ['food']});

	assertEquals(fields(page), ['Canteen', 'A canteen', 'food']);
});

Deno.test('the description of the medium is trimmed before the suggestion, blanks only count as empty', () =>
{
	using page = createEditDialog();
	const img  = page.medium('abc').querySelector('img');

	img.setAttribute('data-description', ' The lobby \n');
	page.editDialog.show(page.medium('abc'), {description: 'A bright hall', tags: []});
	assertEquals(page.description.value, 'The lobby\nA bright hall');

	img.setAttribute('data-description', '  ');
	page.editDialog.show(page.medium('abc'), {description: 'A bright hall', tags: []});
	assertEquals(page.description.value, 'A bright hall');
});

Deno.test('a suggestion without description keeps the one of the medium', () =>
{
	using page = createEditDialog();

	page.editDialog.show(page.medium('abc'), {description: '', tags: []});

	assertEquals(fields(page), ['Lobby', 'The lobby', 'Lobby, hall']);
});

Deno.test('a saved change is sent with the tags as list and shown in the list', async () =>
{
	using page = createEditDialog();
	page.editDialog.show(page.medium('abc'));
	page.filename.value    = 'Main lobby';
	page.description.value = 'The main lobby';
	page.tags.value        = 'lobby, , entrance ';

	const click = await save(page);

	assertEquals(page.mediaService.edits, [['abc', 'Main lobby', 'The main lobby', ['lobby', 'entrance']]]);
	assertEquals(stored(page, 'abc'), ['Main lobby', 'Main lobby', 'The main lobby', 'lobby, entrance']);
	assertEquals(page.errors, []);
	assertEquals(click.defaultPrevented, true);
	assertEquals(page.dialog.hasAttribute('open'), false);
});

Deno.test('a failed save shows the error and keeps the medium and the open dialog with the input', async () =>
{
	using page = createEditDialog();
	page.mediaService.error = new Error('Not allowed');
	page.editDialog.show(page.medium('abc'));
	page.filename.value = 'Main lobby';

	const click = await save(page);

	assertEquals(page.errors, ['Not allowed']);
	assertEquals(stored(page, 'abc'), ['Lobby', 'Lobby', 'The lobby', ' Lobby ,hall,, ']);
	assertEquals(click.defaultPrevented, true);
	assertEquals(page.dialog.hasAttribute('open'), true);
	assertEquals(page.filename.value, 'Main lobby');
});

Deno.test('the save belongs to the medium shown last', async () =>
{
	using page = createEditDialog();
	page.editDialog.show(page.medium('abc'));
	page.editDialog.show(page.medium('def'));

	await save(page);

	assertEquals(page.mediaService.edits.map(edit => edit[0]), ['def']);
	assertEquals(stored(page, 'abc')[0], 'Lobby');
});

Deno.test('the close button cancels', () =>
{
	using page = createEditDialog();
	page.editDialog.show(page.medium('abc'));

	page.document.getElementById('closeEditMediaDialog').dispatchEvent(new Event('click'));

	assertEquals(page.dialog.hasAttribute('open'), false);
	assertEquals(page.dialog.returnValue, 'cancel');
});

function stream(page)
{
	const element = (id) => page.document.getElementById(id);
	return {
		fieldset:     element('editStreamFieldset'),
		url:          element('editStreamUrl'),
		useAuth:      element('editStreamUseAuth'),
		authFieldset: element('editStreamAuthFieldset'),
		username:     element('editStreamUsername'),
		password:     element('editStreamPassword')
	};
}

Deno.test('a stream starts with its URL and its authentication, the credentials are unknown', () =>
{
	using page = createEditDialog();
	const {fieldset, url, useAuth, authFieldset, username, password} = stream(page);

	page.editDialog.show(page.medium('cam'));

	assertEquals([fieldset.hidden, authFieldset.disabled], [false, false]);
	assertEquals([url.value, useAuth.checked], ['rtsp://cam.example.com/1', true]);
	assertEquals([username.value, password.value], ['', '']);

	page.medium('cam').querySelector('img').setAttribute('data-stream-use-auth', 'false');
	page.editDialog.show(page.medium('cam'));

	assertEquals([useAuth.checked, authFieldset.disabled], [false, true]);
});

Deno.test('only streams show the fields of a stream, also after a stream was shown', async () =>
{
	using page = createEditDialog();

	page.editDialog.show(page.medium('cam'));
	page.editDialog.show(page.medium('abc'));
	assertEquals(stream(page).fieldset.hidden, true);

	await save(page);
	assertEquals(page.mediaService.streams, [null]);
});

Deno.test('the credentials can be entered with authentication only', () =>
{
	using page = createEditDialog();
	const {useAuth, authFieldset} = stream(page);
	page.editDialog.show(page.medium('cam'));

	for (const isChecked of [false, true])
	{
		useAuth.checked = isChecked;
		useAuth.dispatchEvent(new Event('change'));
		assertEquals(authFieldset.disabled, !isChecked);
	}
});

Deno.test('a changed stream is sent and the next edit starts with it', async () =>
{
	using page = createEditDialog();
	const {url, username, password} = stream(page);
	page.editDialog.show(page.medium('cam'));
	url.value      = 'rtsp://cam.example.com/2';
	username.value = 'admin';
	password.value = 'secret';

	await save(page);

	assertEquals(page.mediaService.streams, [{
		stream_url: 'rtsp://cam.example.com/2', stream_use_auth: '1', stream_auth_username: 'admin', stream_auth_password: 'secret'
	}]);

	page.editDialog.show(page.medium('cam'));
	assertEquals(url.value, 'rtsp://cam.example.com/2');
	// the credentials of the last edit do not stay in the page
	assertEquals([username.value, password.value], ['', '']);
});

Deno.test('a stream without authentication is sent without credentials', async () =>
{
	using page = createEditDialog();
	const {useAuth, username, password} = stream(page);
	page.editDialog.show(page.medium('cam'));
	username.value  = 'admin';
	password.value  = 'secret';
	useAuth.checked = false;

	await save(page);

	assertEquals(page.mediaService.streams, [{
		stream_url: 'rtsp://cam.example.com/1', stream_use_auth: '', stream_auth_username: '', stream_auth_password: ''
	}]);

	page.editDialog.show(page.medium('cam'));
	assertEquals(useAuth.checked, false);
});
