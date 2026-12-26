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
'use strict';

import {FetchClient}         from "../../../../core/FetchClient.js";
import {EditDialog}          from "./EditDialog.js";
import {ItemSettings}        from "./ItemSettings.js";
import {ItemSettingsForm}    from "./ItemSettingsForm.js";
import {ItemSettingsService} from "./ItemSettingsService.js";

export class ItemSettingsFactory
{
	create()
	{
		return new ItemSettings(new EditDialog(), new ItemSettingsForm(), new ItemSettingsService(new FetchClient()));
	}
}
