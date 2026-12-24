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

/**
 * Takes the owner or the location of another player into the form. Nothing is stored before the user saves the form.
 */
export class MasterDataCopier
{
	#playerService       = null;
	#playerAutocomplete  = null;
	#ownerAutocomplete   = null;
	#flashMessageHandler = null;

	/**
	 * @param ownerAutocomplete the field of the owner, null for a user who must not change it
	 */
	constructor(playerService, playerAutocomplete, ownerAutocomplete, flashMessageHandler)
	{
		this.#playerService       = playerService;
		this.#playerAutocomplete  = playerAutocomplete;
		this.#ownerAutocomplete   = ownerAutocomplete;
		this.#flashMessageHandler = flashMessageHandler;
	}

	init()
	{
		document.getElementById("copy_owner_button").addEventListener("click", () => this.#copy("owner_"));
		document.getElementById("copy_location_button").addEventListener("click", () => this.#copy("location_"));
	}

	/**
	 * @param {string} prefix the fields of the section begin with it
	 */
	async #copy(prefix)
	{
		const playerId = this.#playerAutocomplete.getHiddenIdElement().value;
		if (playerId === "")
			return;

		const result = await this.#playerService.fetchMasterData(playerId);
		if (!result.success)
		{
			this.#flashMessageHandler.showError(result.error_message);
			return;
		}

		for (const [name, value] of Object.entries(result.master_data))
		{
			if (name.startsWith(prefix))
				document.getElementById(name).value = value;
		}

		if (prefix === "owner_")
			this.#ownerAutocomplete?.setInputFields(result.owner.UID, result.owner.username);

		this.#flashMessageHandler.showSuccess(this.#playerAutocomplete.getHiddenIdElement().dataset.copied);
	}
}
