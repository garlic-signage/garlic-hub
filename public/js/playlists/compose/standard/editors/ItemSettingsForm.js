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

import {TransitionFields} from "../TransitionFields.js";

/**
 * The form has only the fields the item and the user may have, a missing one is not sent.
 */
export class ItemSettingsForm
{
	init()
	{
		ItemSettingsForm.#transitionFields().init();
	}

	collectValues()
	{
		const values = {};
		for (const name of ["disabled", "locked", "loggable"])
		{
			const checkbox = document.getElementById("item_" + name);
			if (checkbox !== null)
				values[name] = checkbox.checked;
		}
		for (const name of ["fit", "media_align"])
		{
			const select = document.getElementById("item_" + name);
			if (select !== null)
				values[name] = select.value;
		}

		const transitionFields = ItemSettingsForm.#transitionFields();

		return transitionFields.exists() ? {...values, ...transitionFields.collectValues()} : values;
	}

	static #transitionFields()
	{
		return new TransitionFields("item_transition", "item_transition_duration");
	}
}
