/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2024 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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

import { BaseUploader } from "../BaseUploader.js";
import { UploadApiConfig } from '../UploadApiConfig.js';
import { Utils } from "../../../core/Utils.js";
import { FlashMessageHandler } from "../../../core/FlashMessageHandler.js";


export class StreamUploader extends BaseUploader {

	#flashMessageHandler = new FlashMessageHandler();

	constructor(domElements, directoryView, uploaderDialog, fetchClient) {
		super(domElements, directoryView, uploaderDialog, fetchClient);

		this.#initUseAuthCheckbox();
		this.#initFormValidation();

		this.domElements.startFileUpload.addEventListener("click", this.#uploadClickHandler);

	}

	/**
	 * Set the fieldset state based on the checkbox state and add an event
	 * listener to the checkbox to update the fieldset state when it changes.
	 */
	#initUseAuthCheckbox() {
		this.domElements.streamAuthFieldset.disabled = !(this.domElements.streamUseAuthCheckbox.checked);

		this.domElements.streamUseAuthCheckbox.addEventListener("change", () => {
			this.domElements.streamAuthFieldset.disabled = !this.domElements.streamUseAuthCheckbox.checked;
			this.#validateFields()
		})

	}

	/**
	 * Disable the upload button initially and add event listeners to the form to
	 * validate fields on change and handle invalid events.
	 */
	#initFormValidation() {
		this.disableUploadButton();
		this.domElements.streamForm.addEventListener("input", this.#validateFields);
		this.domElements.streamForm.addEventListener("invalid", this.#invalidStateHandler, {
			capture: true,
		});
	}

	/**
	 * Handler for invalid events on the form and its fields. 
	 * Disables the upload button when a field is invalid.
	 * 
	 * @private
	 */
	#invalidStateHandler = () => {
		this.disableUploadButton()
	}

	/**
	 * Set the state of the upload button based on the form's validity.
	 * If the form is valid, enable the upload button; otherwise, disable it.
	 * This method is called whenever the form's input fields change.
	 * Returns the form validity.
	 * 
	 * @private
	 * @returns {boolean}
	 */
	#validateFields = () => {

		const formIsValid = this.domElements.streamForm.checkValidity()

		if (formIsValid) {
			this.enableUploadButton();
		}

		return formIsValid;
	}

	#uploadClickHandler = (event) => {
		event.preventDefault();
		const formIsValid = this.domElements.streamForm.checkValidity()
		if (!formIsValid) {
			return;
		}
		this.uploadFile()
	}

	async uploadFile() {
		if (this.directoryView.getActiveNodeId() === 0) {
			alert("Choose a directory first.");
			return;
		}

		this.uploaderDialog.disableActions();

		try {
			const formData = new FormData(this.domElements.streamForm);
			formData.append("node_id", String(this.directoryView.getActiveNodeId()));
			formData.append("csrf_token", Utils.csrfToken());

			const result = await this.fetchClient.fetchData(UploadApiConfig.UPLOAD_STREAM_URL, { method: "POST", body: formData });
			if (!result?.success) {
				this.#flashMessageHandler.showError(result?.error_message)
				return;
			}

			this.domElements.streamForm.reset();
			this.domElements.streamAuthFieldset.disabled = true;
			this.disableUploadButton();
		}
		catch (error) {
			this.#flashMessageHandler.showError(error.message)
		}
		finally {
			this.uploaderDialog.enableActions();
		}
	}
}
