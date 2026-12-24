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
import {Utils} from "../../core/Utils.js";

/**
 * A wrong content url takes the player away from the hub, and the hub can not correct it: a changed one is stored
 * only after a question. The stored url and the question are in the data of the form.
 */
export class ContentUrlConfirmation
{
	#isConfirmed = false;

	constructor(form)
	{
		form.addEventListener("submit", async (event) =>
		{
			const url = form.querySelector("[name='content_url']").value.trim();
			if (this.#isConfirmed || url === "" || url === form.dataset.contentUrl)
				return;

			event.preventDefault();
			if (!await Utils.confirmAction(form.dataset.confirm))
				return;

			this.#isConfirmed = true;
			form.requestSubmit();
		});
	}
}
