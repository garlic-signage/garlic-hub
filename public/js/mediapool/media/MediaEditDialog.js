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

export class MediaEditDialog
{
    #dialogElement    = document.getElementById('editMediaDialog');
    #closeElement     = document.getElementById("closeEditMediaDialog");
    #mediaService     = null;
	#editFilename     = document.getElementById("editFilename");
	#editDescription  = document.getElementById("editDescription");
	#editTags         = document.getElementById("editTags");
	#streamFieldset     = document.getElementById("editStreamFieldset");
	#streamUrl          = document.getElementById("editStreamUrl");
	#streamUseAuth      = document.getElementById("editStreamUseAuth");
	#streamAuthFieldset = document.getElementById("editStreamAuthFieldset");
	#streamUsername     = document.getElementById("editStreamUsername");
	#streamPassword     = document.getElementById("editStreamPassword");
	#currentMedia     = null;
	#submitEditMedia = document.getElementById("submitEditMedia");
	#flashMessageHandler = null;

    constructor(mediaService, flashMessageHandler)
    {
        this.#mediaService   = mediaService;
		this.#flashMessageHandler = flashMessageHandler;
        this.#addCancelEvent();
        this.#addSaveEvent();
				this.#streamUseAuth.addEventListener("change", () => this.#toggleStreamAuth());
    }

    /**
     * With a suggestion of the AI its description is added to the one of the medium and its tags to the ones
     * of the medium. The user changes them and saves, or cancels and nothing changed.
     */
    show(currentMedia, suggestion = null)
    {
		this.#currentMedia = currentMedia;
		const img   = currentMedia.querySelector("img");
		let description = img.getAttribute("data-description") ?? "";
		let tags        = this.#splitTags(img.getAttribute("data-tags") ?? "");
		if (suggestion !== null)
		{
			if (suggestion.description !== "")
				description = description.trim() === "" ? suggestion.description : description.trim() + "\n" + suggestion.description;

			const known = tags.map(tag => tag.toLowerCase());
			tags = tags.concat(suggestion.tags.filter(tag => !known.includes(tag.toLowerCase())));
		}
		this.#editFilename.value    = img.getAttribute("data-title");
		this.#editDescription.value = description;
		this.#editTags.value        = tags.join(", ");
		this.#showStream(img);
        this.#dialogElement.showModal();

    }

	/**
	 * The server never sends the credentials: their fields start empty, and empty fields keep the stored ones.
	 */
	#showStream(img)
	{
		this.#streamFieldset.hidden = !img.hasAttribute("data-stream-url");
		this.#streamUrl.value       = img.getAttribute("data-stream-url") ?? "";
		this.#streamUseAuth.checked = img.getAttribute("data-stream-use-auth") === "true";
		this.#streamUsername.value  = "";
		this.#streamPassword.value  = "";
		this.#toggleStreamAuth();
	}

	#toggleStreamAuth()
	{
		this.#streamAuthFieldset.disabled = !this.#streamUseAuth.checked;
	}

	/**
	 * @return {Object|null} the fields of the stream, null for all other media
	 */
	#readStream()
	{
		if (this.#streamFieldset.hidden)
			return null;

		const useAuth = this.#streamUseAuth.checked;
		return {
			"stream_url": this.#streamUrl.value.trim(),
			"stream_use_auth": useAuth ? "1" : "",
			"stream_auth_username": useAuth ? this.#streamUsername.value : "",
			"stream_auth_password": useAuth ? this.#streamPassword.value : ""
		};
	}

	#splitTags(text)
	{
		return text.split(",").map(tag => tag.trim()).filter(tag => tag !== "");
	}

    #addSaveEvent()
    {
        this.#submitEditMedia.addEventListener('click', async (event) => {
			// the form would close the dialog at once: after a failed save the input would be lost
			event.preventDefault();
			const stream = this.#readStream();
			try
			{
				await this.#mediaService.editMedia(
					this.#currentMedia.getAttribute("data-media-id"),
					this.#editFilename.value,
					this.#editDescription.value,
					this.#splitTags(this.#editTags.value),
					stream
				)
			}
			catch (err)
			{
				this.#flashMessageHandler.showError(err.message);
				return;
			}
			this.#currentMedia.querySelector(".media-filename").textContent = this.#editFilename.value;
			this.#currentMedia.querySelector("img").setAttribute("data-title", this.#editFilename.value);
			this.#currentMedia.querySelector("img").setAttribute("data-description", this.#editDescription.value);
			this.#currentMedia.querySelector("img").setAttribute("data-tags", this.#splitTags(this.#editTags.value).join(", "));
			if (stream !== null)
			{
				this.#currentMedia.querySelector("img").setAttribute("data-stream-url", stream.stream_url);
				this.#currentMedia.querySelector("img").setAttribute("data-stream-use-auth", String(stream.stream_use_auth !== ""));
			}
			this.#dialogElement.close();
        });
    }

    #addCancelEvent()
    {
        this.#closeElement.addEventListener("click", () => {
            this.#dialogElement.close("cancel");
        });
    }
}