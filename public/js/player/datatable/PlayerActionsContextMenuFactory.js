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
'use strict';
import {PlayerActionsContextMenu} from "./PlayerActionsContextMenu.js";
import {ActionsContextMenuView} from "../../core/ContextMenu/ActionsContextMenuView.js";

export class PlayerActionsContextMenuFactory
{
	#flashMessageHandler;
	#playerService;
	#playlistDialog;
	#previewOverlay;
	#shareDialog;

	constructor(flashMessageHandler, playerService, playlistDialog, previewOverlay, shareDialog)
	{
		this.#flashMessageHandler = flashMessageHandler;
		this.#playerService       = playerService;
		this.#playlistDialog      = playlistDialog;
		this.#previewOverlay      = previewOverlay;
		this.#shareDialog         = shareDialog;
	}

	create()
	{
		return new PlayerActionsContextMenu(
			new ActionsContextMenuView("playerActionsContextMenuTemplate"),
			this.#flashMessageHandler,
			this.#playerService,
			this.#playlistDialog,
			this.#previewOverlay,
			this.#shareDialog
		);
	}
}
