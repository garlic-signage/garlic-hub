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

/**
 * The table with the transitions: rows are added and removed, all are sent together. The fields with data-type
 * belong to some types only: the variant and the reverse to the wipes, the color to the fade through it.
 */
export class TransitionRows
{
	#form  = null;
	#rows  = null;
	#added = 0;

	constructor(form)
	{
		this.#form = form;
		this.#rows = form.querySelector("#transitionRows");
	}

	init()
	{
		for (const row of this.#rows.querySelectorAll(".transition-row"))
			this.#initRow(row);

		this.#form.querySelector("#addTransition").addEventListener("click", () => this.#add());
	}

	#add()
	{
		const row = this.#form.querySelector("#transitionRow").content.querySelector(".transition-row").cloneNode(true);
		const key = "new" + (++this.#added);
		for (const field of row.querySelectorAll("[name^='transitions[']"))
			field.setAttribute("name", field.getAttribute("name").replace("[new]", "[" + key + "]"));
		row.querySelector("[name='default']").setAttribute("value", key);

		this.#rows.append(row);
		this.#initRow(row);
		row.querySelector("input[type='text']").focus();
	}

	#initRow(row)
	{
		const type   = row.querySelector(".transition-type");
		const update = () =>
		{
			for (const field of row.querySelectorAll("[data-type]"))
			{
				field.disabled = !field.dataset.type.split(" ").includes(type.value);
				field.toggleAttribute("hidden", field.disabled);
			}
		};
		type.addEventListener("change", update);
		update();

		row.querySelector(".remove-transition").addEventListener("click", () =>
		{
			// the default is gone: none
			if (row.querySelector("[name='default']").checked)
				this.#rows.querySelector("#transitionNone").checked = true;
			row.remove();
		});
	}
}
