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
"use strict";
import {PlayerApiConfig} from "../PlayerApiConfig.js";
import {PushHandler}     from "./ActionHandler/PushHandler.js";

/**
 * The playlist of a player: choose another one and save, push it to the player, take it away. The dialog
 * closes with every action, so the row and the messages can be seen.
 */
export class PlaylistDialog
{
	static #FIELD = "player_playlist";

	#autocompleteFactory = null;
	#playerService       = null;
	#flashMessageHandler = null;
	#waitOverlay         = null;

	constructor(autocompleteFactory, playerService, flashMessageHandler, waitOverlay)
	{
		this.#autocompleteFactory = autocompleteFactory;
		this.#playerService       = playerService;
		this.#flashMessageHandler = flashMessageHandler;
		this.#waitOverlay         = waitOverlay;
	}

	/**
	 * @param {number} playerId
	 * @param {Object} rights the answer of the acls endpoint
	 * @param {HTMLElement} cell of the row with the name of the playlist
	 */
	open(playerId, rights, cell)
	{
		// a new dialog for every player, the ids of its fields are only once in the page
		const dialog = document.getElementById("playerPlaylistDialogTemplate").content.querySelector("dialog").cloneNode(true);
		dialog.addEventListener("close", () => dialog.remove());
		dialog.querySelector(".close-button").addEventListener("click", () => dialog.close());
		dialog.querySelector(".dialog-name").textContent = rights.player_name;
		document.body.append(dialog);

		const field = this.#createSearch(cell.textContent.trim());
		this.#addSave(dialog, field, playerId, cell);
		this.#addActions(dialog, field, playerId, rights, cell);
		dialog.showModal();
	}

	#createSearch(name)
	{
		const autocomplete = this.#autocompleteFactory.create(PlaylistDialog.#FIELD, PlayerApiConfig.FIND_PLAYLIST_URI);
		autocomplete.initWithExistingFields();

		const field = autocomplete.getEditFieldElement();
		field.value = name;
		field.addEventListener("focus", () => field.select(), {once: true});
		// the first suggestions come without typing
		field.dispatchEvent(new Event("input"));

		return field;
	}

	/**
	 * The name in the field counts: the browsers do not always tell that a suggestion was chosen.
	 */
	#addSave(dialog, field, playerId, cell)
	{
		const stored = field.value;
		const save   = dialog.querySelector("button[type=submit]");
		const error  = dialog.querySelector(".playlist-error");

		field.addEventListener("input", () => error.hidden = true);
		dialog.querySelector("form").addEventListener("submit", async (event) =>
		{
			event.preventDefault();
			const name = field.value.trim();
			if (name !== "" && name === stored)
			{
				dialog.close();
				return;
			}

			save.disabled   = true;
			const playlists = name === "" ? [] : await this.#playerService.findPlaylists(name);
			save.disabled   = false;
			// closed in the meantime: nothing is changed
			if (!dialog.hasAttribute("open"))
				return;

			if (playlists.success === false)
			{
				dialog.close();
				this.#flashMessageHandler.showError(playlists.error_message);
				return;
			}

			const playlist = playlists.find(playlist => playlist.name === name);
			if (playlist === undefined)
				error.hidden = false;
			else
				await this.#replace(dialog, playerId, playlist.id, cell);
		});
	}

	#addActions(dialog, field, playerId, rights, cell)
	{
		const stored   = field.value;
		const push     = dialog.querySelector(".push-playlist");
		const unassign = dialog.querySelector(".unassign-playlist");

		push.hidden     = !rights.has_playlist || !rights.is_intranet;
		unassign.hidden = !rights.has_playlist;

		// the player would get the stored playlist, not the one in the field
		field.addEventListener("input", () => push.disabled = field.value.trim() !== stored);
		unassign.addEventListener("click", () => this.#replace(dialog, playerId, 0, cell));
		push.addEventListener("click", () => dialog.close());
		new PushHandler(this.#flashMessageHandler, this.#playerService, this.#waitOverlay, playerId).addPushPlaylistListener(push);
	}

	/**
	 * @param {number|string} playlistId 0 for none
	 */
	async #replace(dialog, playerId, playlistId, cell)
	{
		dialog.close();
		const result = await this.#playerService.replacePlaylist(playerId, playlistId);
		if (result.success)
			cell.replaceChildren(...(playlistId === 0 ? [] : [this.#createLink(playlistId, result.playlist_name, dialog.dataset.linkTitle)]));
		else
			this.#flashMessageHandler.showError(result.error_message);
	}

	/**
	 * As in the rows of the server.
	 */
	#createLink(playlistId, name, title)
	{
		const link = document.createElement("a");
		link.href        = "/playlists/compose/" + playlistId;
		link.title       = title;
		link.textContent = name;

		return link;
	}
}
