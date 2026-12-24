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
import {AutocompleteFactory} from "../../core/AutocompleteFactory.js";
import {FetchClient}         from "../../core/FetchClient.js";
import {FlashMessageHandler} from "../../core/FlashMessageHandler.js";
import {PlayerService}       from "../PlayerService.js";
import {MasterDataCopier}    from "./MasterDataCopier.js";

document.addEventListener("DOMContentLoaded", function()
{
	const autocompleteFactory = new AutocompleteFactory();

	// only the admins have the field of the owner
	let ownerAutocomplete = null;
	if (document.getElementById("UID") !== null)
	{
		ownerAutocomplete = autocompleteFactory.create("UID", "/async/users/find/");
		ownerAutocomplete.initWithExistingFields();
	}

	const playerAutocomplete = autocompleteFactory.create("copy_player", "/async/player/find/");
	playerAutocomplete.initWithExistingFields();

	new MasterDataCopier(new PlayerService(new FetchClient()), playerAutocomplete, ownerAutocomplete, new FlashMessageHandler("body")).init();
});
