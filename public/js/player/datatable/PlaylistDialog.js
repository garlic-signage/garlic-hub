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
import {PushHandler} from "./ActionHandler/PushHandler.js";

/**
 * The playlist of a player: choose another one, push it to the player, take it away. A chosen playlist is
 * assigned at once. The dialog closes with every action, so the row and the messages can be seen.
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

		this.#addSearch(dialog, playerId, rights, cell);
		this.#addActions(dialog, playerId, rights, cell);
		dialog.showModal();
	}

	#addSearch(dialog, playerId, rights, cell)
	{
		const autocomplete = this.#autocompleteFactory.create(PlaylistDialog.#FIELD, "/async/playlists/find/for-player/");
		autocomplete.initWithExistingFields();

		const field = autocomplete.getEditFieldElement();
		field.value = cell.textContent.trim();
		field.addEventListener("focus", () => field.select(), {once: true});
		// the first suggestions come without typing
		field.dispatchEvent(new Event("input"));

		autocomplete.getHiddenIdElement().addEventListener("selectedFromDataList", (event) =>
		{
			// the field also reports its text when it loses the focus
			if (dialog.hasAttribute("open") && Number(event.target.value) !== Number(rights.playlist_id))
				this.#replace(dialog, playerId, event.target.value, cell);
		});
	}

	#addActions(dialog, playerId, rights, cell)
	{
		const push     = dialog.querySelector(".push-playlist");
		const unassign = dialog.querySelector(".unassign-playlist");

		push.hidden     = !rights.has_playlist || !rights.is_intranet;
		unassign.hidden = !rights.has_playlist;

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
