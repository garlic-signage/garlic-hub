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
import {assertEquals}  from "@std/assert";
import {createDom}     from "@support/dom.js";
import {PlaylistDialog} from "@js/player/datatable/PlaylistDialog.js";

// the dialog of templates/player/datatable.mustache and the cell of the row
const PAGE = `
	<template id="playerPlaylistDialogTemplate">
		<dialog class="player-playlist" data-link-title="Go to playlist">
			<header><span class="dialog-name"></span><button class="close-button"></button></header>
			<form><input id="player_playlist_search"><p class="playlist-error" hidden></p>
				<button type="submit"></button><button class="push-playlist"></button><button class="unassign-playlist"></button></form>
		</dialog>
	</template>
	<ul><li class="playlist_id"> <a href="/playlists/compose/5">Lobby</a> </li></ul>`;

const RIGHTS = {has_playlist: true, playlist_id: 5, is_intranet: true, player_name: "Eingang"};

function openDialog(rights = {})
{
	const dom      = createDom(PAGE);
	const calls    = [];
	const messages = [];
	const waiting  = [];
	const service  = {
		replaced: {success: true, playlist_name: "Neue Liste"},
		found:    [{id: 8, name: "Neue Liste 2"}, {id: 9, name: "Neue Liste"}],
		async findPlaylists(name) { calls.push(["findPlaylists", name]); return this.found; },
		async replacePlaylist(playerId, playlistId) { calls.push(["replacePlaylist", playerId, playlistId]); return this.replaced; },
		async pushPlaylist(playerId) { calls.push(["pushPlaylist", playerId]); return {success: true, message: "Sent"}; }
	};
	const created  = [];
	const inputs   = [];
	const byId     = (id) => dom.document.querySelector("body > dialog").querySelector("#" + id);
	const factory  = {create: (name, url) =>
	{
		created.push([name, url]);
		return {
			initWithExistingFields: () => byId(name + "_search").addEventListener("input", (event) => inputs.push(event.target.value)),
			getEditFieldElement:    () => byId(name + "_search")
		};
	}};
	const flash = {showError: (text) => messages.push("error: " + text), showSuccess: (text) => messages.push("success: " + text), clearAllMessages: () => {}};
	const cell  = dom.document.querySelector(".playlist_id");
	new PlaylistDialog(factory, service, flash, {start: () => waiting.push("start"), stop: () => waiting.push("stop")}).open(7, {...RIGHTS, ...rights}, cell);

	const dialog = dom.document.querySelector("body > dialog");
	return {
		calls, messages, waiting, service, created, inputs, cell, dialog,
		find:   (css) => dialog.querySelector(css),
		isOpen: () => dom.document.querySelector("body > dialog") !== null,
		click:  async (css) => { dialog.querySelector(css).dispatchEvent(new Event("click")); await new Promise(resolve => setTimeout(resolve, 0)); },
		type:   (name) =>
		{
			dialog.querySelector("#player_playlist_search").value = name;
			dialog.querySelector("#player_playlist_search").dispatchEvent(new Event("input"));
		},
		save:   async () => { dialog.querySelector("form").dispatchEvent(new Event("submit", {cancelable: true})); await new Promise(resolve => setTimeout(resolve, 0)); },
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

Deno.test("the dialog shows the player with its playlist and asks for the first suggestions", () =>
{
	using page = openDialog();

	assertEquals(page.find(".dialog-name").textContent, "Eingang");
	assertEquals(page.created, [["player_playlist", "/async/playlists/find/for-player/"]]);
	assertEquals(page.inputs, ["Lobby"]);
	assertEquals([".push-playlist", ".unassign-playlist"].map(css => page.find(css).hidden), [false, false]);
});

for (const [name, rights, hidden] of [
	["without a playlist there is only the search", {has_playlist: false, playlist_id: 0}, [true, true]],
	["only a player in the intranet gets a push", {is_intranet: false}, [true, false]]
])
{
	Deno.test(name, () =>
	{
		using page = openDialog(rights);

		assertEquals([".push-playlist", ".unassign-playlist"].map(css => page.find(css).hidden), hidden);
	});
}

Deno.test("save assigns the playlist with this name, the link to it is in the row", async () =>
{
	using page = openDialog();

	page.type(" Neue Liste ");
	assertEquals(page.calls, []);
	await page.save();

	assertEquals(page.calls, [["findPlaylists", "Neue Liste"], ["replacePlaylist", 7, 9]]);
	const link = page.cell.querySelector("a");
	assertEquals([link.getAttribute("href"), link.title], ["/playlists/compose/9", "Go to playlist"]);
	assertEquals([page.cell.textContent, page.isOpen(), page.messages], ["Neue Liste", false, []]);
});

for (const name of ["Neue", ""])
{
	Deno.test(`without a playlist "${name}" the dialog stays and says it until the next input`, async () =>
	{
		using page = openDialog();

		page.type(name);
		await page.save();

		assertEquals([page.isOpen(), page.find(".playlist-error").hidden, page.find("button[type=submit]").disabled], [true, false, false]);
		assertEquals(page.calls.filter(([call]) => call === "replacePlaylist"), []);

		page.type("Neue Liste");
		assertEquals(page.find(".playlist-error").hidden, true);
	});
}

Deno.test("a save without a change only closes", async () =>
{
	using page = openDialog();

	await page.save();

	assertEquals([page.calls, page.isOpen()], [[], false]);
});

Deno.test("the close button changes nothing, also while the playlist is searched", async () =>
{
	using page = openDialog();
	page.type("Neue Liste");

	const saved = page.save();
	page.find(".close-button").dispatchEvent(new Event("click"));
	await saved;

	assertEquals([page.calls, page.isOpen()], [[["findPlaylists", "Neue Liste"]], false]);
	assertEquals(page.cell.textContent, " Lobby ");
});

Deno.test("a failed search shows its error", async () =>
{
	using page = openDialog();
	page.service.found = {success: false, error_message: "Timeout"};

	page.type("Neue Liste");
	await page.save();

	assertEquals([page.messages, page.isOpen()], [["error: Timeout"], false]);
});

Deno.test("the push waits for the save of another playlist", () =>
{
	using page = openDialog();
	assertEquals(page.find(".push-playlist").disabled, false);

	page.type("Neue Liste");
	assertEquals(page.find(".push-playlist").disabled, true);

	page.type("Lobby");
	assertEquals(page.find(".push-playlist").disabled, false);
});

Deno.test("the playlist is taken away", async () =>
{
	using page = openDialog();

	await page.click(".unassign-playlist");

	assertEquals(page.calls, [["replacePlaylist", 7, 0]]);
	assertEquals([page.cell.textContent, page.isOpen()], ["", false]);
});

Deno.test("a refused change shows the error and keeps the row", async () =>
{
	using page = openDialog();
	page.service.replaced = {success: false, error_message: "Not allowed"};

	page.type("Neue Liste");
	await page.save();

	assertEquals([page.messages, page.cell.textContent], [["error: Not allowed"], " Lobby "]);
});

Deno.test("the push closes the dialog and shows its result", async () =>
{
	using page = openDialog();

	await page.click(".push-playlist");

	assertEquals([page.calls, page.messages, page.isOpen()], [[["pushPlaylist", 7]], ["success: Sent"], false]);
	assertEquals(page.waiting, ["start", "stop"]);
});
