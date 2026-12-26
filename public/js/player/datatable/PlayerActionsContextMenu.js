/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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
import {ActionsContextMenu} from "../../core/ContextMenu/ActionsContextMenu.js";

export class PlayerActionsContextMenu extends ActionsContextMenu
{
	#playerService  = null;
	#playlistDialog = null;
	#previewOverlay = null;
	#shareDialog    = null;

	constructor(contextMenuView, flashMessageHandler, playerService, playlistDialog, previewOverlay, shareDialog)
	{
		super(contextMenuView, flashMessageHandler);
		this.#playerService  = playerService;
		this.#playlistDialog = playlistDialog;
		this.#previewOverlay = previewOverlay;
		this.#shareDialog    = shareDialog;
	}

	async determineRights(playerId)
	{
		return await this.#playerService.determineRights(playerId);
	}

	prepare(rights)
	{
		this.addDelete(rights.can_delete, (playerId) => this.#playerService.delete(playerId));

		this.view.item("playlist").addEventListener("click", () =>
			this.#playlistDialog.open(this.unitId, rights, document.querySelector('ul.results-body[data-id="' + this.unitId + '"] li.playlist_id'))
		);

		if (rights.has_playlist)
			this.view.item("preview").addEventListener("click", () => this.#previewOverlay.open(this.unitId, rights.uuid, rights.player_name));
		else
			this.view.remove("preview");

		this.view.setLink("master-data", "/player/master-data/" + this.unitId);
		if (rights.has_screen_times)
			this.view.setLink("screen-times", "/player/screen-times/" + this.unitId);
		else
			this.view.remove("screen-times");
		if (rights.has_reports)
			this.view.setLink("reports", "/player/reports/" + this.unitId);
		else
			this.view.remove("reports");
		if (rights.can_maintain)
			this.view.setLink("device-management", "/player/device-management/" + this.unitId);
		else
			this.view.remove("device-management");
		this.#shareDialog.attachTo(this.view.item("share"), this.unitId, rights.can_share);
	}
}
