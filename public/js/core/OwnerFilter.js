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
import {AutocompleteFactory} from "./AutocompleteFactory.js";

/**
 * The filter for the owner in the overviews. Only the admins have the field.
 */
export class OwnerFilter
{
	static init(autocompleteFactory = new AutocompleteFactory())
	{
		const field = document.getElementById("UID_search");
		if (field === null)
			return;

		const autocomplete = autocompleteFactory.create("UID", "/async/users/find/");
		// a typed text is searched in the names. The selection of a name sets the number of the user afterwards
		field.addEventListener("input", () => autocomplete.getHiddenIdElement().value = field.value.trim());
		autocomplete.initWithExistingFields();
	}
}
