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

/**
 * The select of the transition and its duration, in the dialog of the playlist and of an item.
 */
export class TransitionFields
{
	#type     = null;
	#duration = null;

	constructor(typeId, durationId)
	{
		this.#type     = document.getElementById(typeId);
		this.#duration = document.getElementById(durationId);
	}

	/**
	 * Audio and nested playlists have no transition.
	 */
	exists()
	{
		return this.#type !== null;
	}

	init()
	{
		if (!this.exists())
			return;

		this.#type.addEventListener("change", () => this.#toggleDuration());
		this.#toggleDuration();
	}

	setValues(values)
	{
		this.#type.value     = values.transition;
		this.#duration.value = values.transition_duration.toString();
		this.#toggleDuration();
	}

	collectValues()
	{
		return {transition: this.#type.value, transition_duration: Number(this.#duration.value)};
	}

	/**
	 * A cut has no duration.
	 */
	#toggleDuration()
	{
		this.#duration.disabled = ["", "none"].includes(this.#type.value);
	}
}
