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
import {assertEquals, assertInstanceOf}     from "@std/assert";
import {stub}                               from "@std/testing/mock";
import {assertSameElement, createDom}       from "@support/dom.js";
import {replaceGlobals}                     from "@support/globals.js";
import {PlayerActionsContextMenu}           from "@js/player/datatable/PlayerActionsContextMenu.js";
import {PlayerActionsContextMenuFactory}    from "@js/player/datatable/PlayerActionsContextMenuFactory.js";

// the menu of templates/player/datatable.mustache and a row of the datatable with the playlist of the player
const PAGE = `
	<template id="playerActionsContextMenuTemplate">
		<ul class="context-menu">
			<li class="playlist">Playlist</li>
			<li class="device-management"><a href="">Device management</a></li>
			<li class="preview">Preview</li>
			<li class="master-data"><a href="">Master data</a></li>
			<li class="screen-times"><a href="">Screen times</a></li>
			<li class="reports"><a href="">Reports</a></li>
			<li class="share">Share</li>
			<li class="delete" data-confirm="Delete the player?">Delete</li>
		</ul>
	</template>
	<ul class="results-listing">
		<li><ul class="results-body" data-id="7">
			<li class="playlist_id">Lobby</li>
			<li><button class="player-contextmenu" data-action-id="7">…</button></li>
		</ul></li>
	</ul>`;

const ALL_RIGHTS = {
	can_edit: true, can_delete: true, can_share: true, can_maintain: true, has_reports: true, has_screen_times: true, has_playlist: true, playlist_id: 5, is_intranet: true,
	uuid: '11111111-1111-4111-8111-111111111111', player_name: 'Eingang'
};

/**
 * Answers with the rights and the results set by the test.
 */
class FakePlayerService
{
	calls    = [];
	rights   = ALL_RIGHTS;

	async determineRights(playerId)
	{
		this.calls.push(['determineRights', playerId]);
		return this.rights;
	}

	async delete(playerId)
	{
		this.calls.push(['delete', playerId]);
		return {success: true};
	}
}

function createPage()
{
	const dom          = createDom(PAGE);
	// the datatable cannot be loaded again: the row of the player is removed instead
	const globals      = replaceGlobals({window: {scrollY: 0, location: {href: 'https://hub.example.com/player'}}, fetch: () => Promise.reject(new Error('offline'))});
	const service      = new FakePlayerService();
	const playlists    = [];
	const previews     = [];
	const shared       = [];
	const messages     = [];
	const factory      = new PlayerActionsContextMenuFactory(
		{
			showError:        (message) => messages.push('error: ' + message),
			showSuccess:      (message) => messages.push('success: ' + message),
			clearAllMessages: () => {}
		},
		service,
		{open: (playerId, rights, cell) => playlists.push([playerId, rights, cell])},
		{open: (playerId, uuid, name) => previews.push([playerId, uuid, name])},
		{attachTo: (item, unitId, allowed) => { shared.push([item, unitId, allowed]); if (!allowed) item.remove(); }}
	);

	return {
		document: dom.document, service, playlists, previews, shared, messages, factory,
		button: dom.document.querySelector('.player-contextmenu'),
		cell:   dom.document.querySelector('li.playlist_id'),
		[Symbol.dispose]: () => { globals[Symbol.dispose](); dom[Symbol.dispose](); }
	};
}

async function open(page)
{
	const menu = page.factory.create();
	await menu.init({clientX: 300, clientY: 40}, page.button);
	return menu;
}

function entries(page)
{
	return [...page.document.querySelectorAll('body > .context-menu li')].map(item => item.className);
}

async function flush()
{
	for (let i = 0; i < 5; i++)
		await new Promise(resolve => setTimeout(resolve, 0));
}

async function click(page, className)
{
	page.document.querySelector(`body > .context-menu .${className}`).dispatchEvent(new Event('click', {cancelable: true}));
	await flush();
}

Deno.test('the factory builds the menu of the players from its template', () =>
{
	using page = createPage();

	const menu = page.factory.create();

	assertInstanceOf(menu, PlayerActionsContextMenu);
	assertEquals(menu.view.menu.querySelectorAll('li').length, 8);
});

Deno.test('the rights of the player are asked for the clicked row', async () =>
{
	using page = createPage();

	const menu = await open(page);

	assertEquals(page.service.calls, [['determineRights', 7]]);
	assertEquals(menu.unitId, 7);
});

Deno.test('a player with a playlist has every entry', async () =>
{
	using page = createPage();

	await open(page);

	assertEquals(entries(page), ['playlist', 'device-management', 'preview', 'master-data', 'screen-times', 'reports', 'share', 'delete']);
	assertEquals(page.document.querySelector('body > .context-menu .master-data a').getAttribute('href'), '/player/master-data/7');
	assertEquals(page.document.querySelector('body > .context-menu .screen-times a').getAttribute('href'), '/player/screen-times/7');
	assertEquals(page.document.querySelector('body > .context-menu .reports a').getAttribute('href'), '/player/reports/7');
	assertEquals(page.document.querySelector('body > .context-menu .device-management a').getAttribute('href'), '/player/device-management/7');
});

Deno.test('a player whose model has no screen times has no entry for them', async () =>
{
	using page = createPage();
	page.service.rights = {...ALL_RIGHTS, has_screen_times: false};

	await open(page);

	assertEquals(entries(page).includes('screen-times'), false);
});

Deno.test('a player without a playlist has no preview', async () =>
{
	using page = createPage();
	page.service.rights = {...ALL_RIGHTS, has_playlist: false};

	await open(page);

	assertEquals(entries(page), ['playlist', 'device-management', 'master-data', 'screen-times', 'reports', 'share', 'delete']);
});

Deno.test('the share dialog gets its entry, the player and the right', async () =>
{
	using page = createPage();
	page.service.rights = {...ALL_RIGHTS, can_share: false, can_delete: false};

	await open(page);

	const [[item, unitId, allowed]] = page.shared;
	assertEquals([item.className, unitId, allowed], ['share', 7, false]);
	assertEquals(entries(page), ['playlist', 'device-management', 'preview', 'master-data', 'screen-times', 'reports']);
});

Deno.test('the device management is for the admins of the player', async () =>
{
	using page = createPage();
	page.service.rights = {...ALL_RIGHTS, can_maintain: false};

	await open(page);

	assertEquals(entries(page), ['playlist', 'preview', 'master-data', 'screen-times', 'reports', 'share', 'delete']);
});

Deno.test('without reports in the settings there is no entry for them', async () =>
{
	using page = createPage();
	page.service.rights = {...ALL_RIGHTS, has_reports: false};

	await open(page);

	assertEquals(entries(page), ['playlist', 'device-management', 'preview', 'master-data', 'screen-times', 'share', 'delete']);
});

Deno.test('without the right to edit there is no menu', async () =>
{
	using page = createPage();
	page.service.rights = {...ALL_RIGHTS, can_edit: false};

	await open(page);

	assertEquals(entries(page), []);
});

Deno.test('the preview plays as the player', async () =>
{
	using page = createPage();
	await open(page);

	await click(page, 'preview');

	assertEquals(page.previews, [[7, '11111111-1111-4111-8111-111111111111', 'Eingang']]);
});

Deno.test('the dialog of the playlist gets the player, its rights and the cell of the row', async () =>
{
	using page = createPage();
	await open(page);

	await click(page, 'playlist');

	const [[playerId, rights, cell]] = page.playlists;
	assertEquals([playerId, rights], [7, ALL_RIGHTS]);
	assertSameElement(cell, page.cell);
});

Deno.test('a confirmed delete deletes the player', async () =>
{
	using page     = createPage();
	using _confirm = stub(globalThis, 'confirm', () => true);
	await open(page);

	await click(page, 'delete');

	assertEquals(page.service.calls.at(-1), ['delete', 7]);
	assertEquals(page.document.querySelector('ul[data-id="7"]'), null);
});
