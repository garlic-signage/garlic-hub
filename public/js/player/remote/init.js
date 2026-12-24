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
import {PageTabs}               from "../../core/PageTabs.js";
import {ContentUrlConfirmation} from "./ContentUrlConfirmation.js";

document.addEventListener("DOMContentLoaded", function()
{
	PageTabs.init(document.getElementById("remoteMaintenance"));

	// only a player which fetches its configuration from the hub has this form
	const form = document.getElementById("remoteConfiguration");
	if (form !== null)
		new ContentUrlConfirmation(form);
});
