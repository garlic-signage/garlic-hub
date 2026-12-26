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

import {Utils} from "../../../../core/Utils.js";
import {FlashMessageHandler} from "../../../../core/FlashMessageHandler.js";
import {PlaylistsProperties} from "../playlists/PlaylistsProperties.js";

export class Item
{
	#itemData = null
	#itemsService = null;
	#widgetFactory = null;
	#conditionalPlayFactory = null;
	#triggerFactory = null;
	#itemSettingsFactory = null;
	#onMetricsChanged = null;
	#listItem = null;
	#playlistItem = null;
	#cmsEdition = document.getElementById("cms_edition").value;
	#belongsToMasterPlaylist = false;
	#previewAction         = null;
	#linkPlaylistAction    = null;
	#editTemplateAction    = null;
	#conditionalPlayAction = null;
	#editTriggerAction     = null;
	#editWidgetAction      = null;
	#editSettingsAction    = null;
	#copyItemAction        = null;
	#deleteItemAction      = null;
	#itemName     = null;
	#editItemName = false;
	#itemDuration = null;
	#flashMessageHandler     = new FlashMessageHandler();

	constructor(itemData, itemsService, widgetFactory, conditionalPlayFactory, triggerFactory, itemSettingsFactory)
	{
		this.#itemData = itemData;
		this.#itemsService = itemsService;
		this.#widgetFactory = widgetFactory;
		this.#conditionalPlayFactory = conditionalPlayFactory;
		this.#triggerFactory = triggerFactory;
		this.#itemSettingsFactory = itemSettingsFactory;
	}

	/**
	 * @param {function(Object): void} callback a disabled item does not count in the metrics of the playlist
	 */
	set onMetricsChanged(callback)
	{
		this.#onMetricsChanged = callback;
	}


	set belongsToMasterPlaylist(value)
	{
		this.#belongsToMasterPlaylist = value;
	}

	get previewAction()
	{
		return this.#previewAction;
	}

	get linkPlaylistAction()
	{
		return this.#linkPlaylistAction;
	}

	get editTemplateAction()
	{
		return this.#editTemplateAction;
	}

	get conditionalPlayAction()
	{
		return this.#conditionalPlayAction;
	}

	get editTriggerAction()
	{
		return this.#editTriggerAction;
	}

	get editWidgetAction()
	{
		return this.#editWidgetAction;
	}

	get editSettingsAction()
	{
		return this.#editSettingsAction;
	}

	get copyItemAction()
	{
		return this.#copyItemAction;
	}

	get deleteItemAction()
	{
		return this.#deleteItemAction;
	}

	buildItemElement()
	{
		const template = document.getElementById("playlistItemTemplate");
		const playlistItem = template.content.cloneNode(true);
		this.#playlistItem = playlistItem;

		const listItem = playlistItem.querySelector(".playlist-item");
		listItem.dataset.mediaId = this.#itemData.file_resource;
		this.#listItem = listItem;
		listItem.id = "itemId-" + this.#itemData.item_id;

		const thumbnail = playlistItem.querySelector('img');
		thumbnail.src = this.#itemData.urls.thumbnail;
		thumbnail.alt = this.#itemData.item_name;

		this.#itemName = playlistItem.querySelector('.item-name');
		this.#buildItemName()

		this.#itemDuration = playlistItem.querySelector('.item-duration');
		this.#buildItemDuration();

		playlistItem.querySelector('.actions').setAttribute('data-item-id', this.#itemData.item_id)
		this.#initActions();

		return playlistItem;
	}

	#buildItemName()
	{
		this.#itemName.textContent = this.#itemData.item_name;
		if (this.#itemData.item_type === "mediapool" && !this.#isLocked())
		{
			this.#itemName.contentEditable = true;
			this.#itemName.addEventListener('keydown', (event) => {
				if (event.key === 'Enter')
				{
					event.preventDefault(); // prevent a carriage return.
					this.#itemsService.editItem(this.#itemData.item_id, 'item_name', this.#itemName.textContent)
					this.#editItemName = false;
					this.#itemName.blur();
					PlaylistsProperties.notifySave();
				}
			});
			this.#itemName.addEventListener('focus', () => {
				this.#editItemName = true;
			});
			this.#itemName.addEventListener('blur', () => {
				if (this.#editItemName)
				{
					this.#itemsService.editItem(this.#itemData.item_id, 'item_name', this.#itemName.textContent)
					this.#editItemName = false;
					PlaylistsProperties.notifySave();
				}
			});
		}
	}

	#buildItemDuration()
	{
		this.#itemDuration.textContent = Utils.formatSecondsToTime(this.#itemData.item_duration);
		this.#itemDuration.dataset.seconds = this.#itemData.item_duration;
		if (this.#isLocked())
			return;

		this.#itemDuration.addEventListener('click', (event) => {
			const target = event.target;
			// Stryker disable next-line ConditionalExpression: the duration is a span without children, it is always the target
			if (target.tagName === "SPAN")
			{
				const inputGroup = document.createElement("span");
				inputGroup.classList.add("item-duration-input");
				const inputField = document.createElement("input");
				inputField.type = 'number';
				inputField.min = 0;
				inputField.step = 1;
				inputField.value = target.dataset.seconds;
				inputGroup.appendChild(inputField);

				const resetButton = document.createElement("i");
				resetButton.classList.add("duration-reset");
				resetButton.classList.add("bi");
				resetButton.classList.add("bi-arrow-clockwise");
				inputGroup.appendChild(resetButton);

				// the state of this field: Enter, the reset and the blur when the field leaves the page come
				// one after the other, only one saves. Browsers differ whether a removed field gets a blur.
				let state = "editing"; // editing, saving, done
				const save = async () => {
					if (state !== "editing")
						return;

					// Stryker disable next-line StringLiteral: only "editing" counts, any other state blocks
					state = "saving";
					// a failed save keeps the field for a correction
					// Stryker disable next-line StringLiteral: only "editing" counts, any other state blocks
					state = await this.#saveDuration(inputField) ? "done" : "editing";
				};

				// the field keeps the focus: its blur would remove the button before the click
				resetButton.addEventListener('mousedown', (event) => event.preventDefault());
				resetButton.addEventListener('click', async () => {
					if (state !== "editing")
						return;

					// Stryker disable next-line StringLiteral: only "editing" counts, any other state blocks
					state = "saving";
					const result = await this.#itemsService.fetchDefaultSeconds(this.#itemData.item_id);
					state = "editing";
					if (!result.success)
					{
						this.#flashMessageHandler.showError(result.error_message);
						return;
					}

					inputField.value = result.item.default_duration;
					await save();
				});

				inputField.addEventListener('blur', () => save());

				inputField.addEventListener('keydown', (event) => {
					if (event.key === 'Enter')
						save();
				});

				target.parentNode.replaceChild(inputGroup, target);
				inputField.focus();
			}
		});
	}

	/**
	 * @return {Promise<boolean>} whether the duration was saved and the field closed
	 */
	async #saveDuration(inputElement)
	{
		const result = await this.#itemsService.editItem(this.#itemData.item_id, 'item_duration', inputElement.value);
		if (!result.success)
		{
			this.#flashMessageHandler.showError(result.error_message);
			return false;
		}

		this.#itemDuration.dataset.seconds = result.data;
		this.#itemDuration.textContent = Utils.formatSecondsToTime(result.data);

		// the whole field with its button goes, not only the input
		inputElement.closest(".item-duration-input").replaceWith(this.#itemDuration);
		PlaylistsProperties.notifySave();
		return true;
	}

	/**
	 * Locked by an admin: this user may only move the item.
	 */
	#isLocked()
	{
		return this.#itemData.is_locked === true;
	}

	#showSettings()
	{
		const DISABLED   = 1;
		const properties = this.#itemData.properties ?? "";

		this.#listItem.classList.toggle("disabled", (this.#itemData.flags & DISABLED) !== 0);
		this.#editSettingsAction?.classList.toggle("icon-values-setted", this.#itemData.flags > 0 || (properties !== "" && properties !== "a:0:{}"));
	}

	#initSettings()
	{
		this.#editSettingsAction = this.#playlistItem.querySelector('.edit-settings');
		this.#editSettingsAction.addEventListener("click", async () =>
		{
			const itemSettings = this.#itemSettingsFactory.create();
			if (!this.#isLoaded(await itemSettings.fetch(this.#itemData.item_id)))
				return;

			itemSettings.initDialog((saved) =>
			{
				this.#itemData.flags      = saved.flags;
				this.#itemData.properties = saved.properties;
				this.#showSettings();
				this.#onMetricsChanged(saved.playlist_metrics);
			});
		});
	}

	#isLoaded(result)
	{
		if (result.success === true)
			return true;

		this.#flashMessageHandler.showError(result.error_message);
		return false;
	}

	#initActions()
	{
		this.#previewAction = this.#playlistItem.querySelector('.item-preview');

		if (this.#itemData.item_type === "playlist")
		{
			this.#linkPlaylistAction = this.#playlistItem.querySelector('.link-playlist');
			this.#linkPlaylistAction.href = "/playlists/compose/" + this.#itemData.file_resource;
		}
		else
			this.#playlistItem.querySelector('.link-playlist').remove();

		if (this.#isLocked())
		{
			for (const action of ['.edit-template', '.conditional-play', '.edit-trigger', '.edit-widget', '.edit-settings', '.copy-item', '.delete-item'])
				this.#playlistItem.querySelector(action).remove();

			this.#showSettings();
			return;
		}

		this.#initSettings();
		this.#showSettings();

		if (this.#itemData.item_type === "template")
		{
			this.#editTemplateAction = this.#playlistItem.querySelector('.edit-template');
			this.#editTemplateAction.href = "/playlist-item/composer/" + this.#itemData.item_id;
		}
		else
			this.#playlistItem.querySelector('.edit-template').remove();

		if (this.#cmsEdition !== "core")
		{
			// these editors are part of the core edition only: without them the buttons would do nothing
			this.#playlistItem.querySelector('.conditional-play').remove();
			this.#playlistItem.querySelector('.edit-trigger').remove();
		}
		else
		{
			this.#conditionalPlayAction = this.#playlistItem.querySelector('.conditional-play');
			if (this.#itemData.conditional === undefined || this.#itemData.conditional === "" || this.#itemData.conditional === "a:0:{}")
				// Stryker disable next-line StringLiteral: the template has no mark, the remove is only for safety
				this.#conditionalPlayAction.classList.remove("icon-values-setted");
			else
				this.#conditionalPlayAction.classList.add("icon-values-setted");

			if (this.#belongsToMasterPlaylist)
			{
				this.#editTriggerAction     = this.#playlistItem.querySelector('.edit-trigger');
				if (this.#itemData.begin_trigger === undefined || this.#itemData.begin_trigger === "" || this.#itemData.begin_trigger === "a:0:{}")
					// Stryker disable next-line StringLiteral: the template has no mark, the remove is only for safety
					this.#editTriggerAction.classList.remove("icon-values-setted");
				else
					this.#editTriggerAction.classList.add("icon-values-setted");
			}
			else
			{
				this.#playlistItem.querySelector('.edit-trigger').remove();
			}
		}

		if (this.#conditionalPlayAction !== null)
		{
			this.#conditionalPlayAction.addEventListener("click", async () =>
			{
				let conditionalPlay = this.#conditionalPlayFactory.create();
				if (this.#isLoaded(await conditionalPlay.fetch(this.#itemData.item_id)))
					conditionalPlay.initDialog(this.#conditionalPlayAction);
			});
		}
		if (this.#editTriggerAction !== null)
		{
			this.#editTriggerAction.addEventListener("click", async () =>
			{
				let trigger = this.#triggerFactory.create();
				if (this.#isLoaded(await trigger.fetchBeginTrigger(this.#itemData.item_id)))
					trigger.initDialog(this.#editTriggerAction);
			});
		}
		if (this.#itemData.mimetype === "application/widget" && this.#itemData.content_data !== "")
		{
			this.#editWidgetAction  = this.#playlistItem.querySelector('.edit-widget');
			this.#editWidgetAction.addEventListener("click", async () =>
			{
				let widget = this.#widgetFactory.create();
				if (this.#isLoaded(await widget.fetch(this.#itemData.item_id)))
					widget.initDialog();
			});
		}
		else
			this.#playlistItem.querySelector('.edit-widget').remove();

		// Stryker disable all: an empty listener, the link opens the composer by itself
		if (this.#editTemplateAction !== null)
		{
			this.#editTemplateAction.addEventListener("click", async () =>
			{

			});
		}
		// Stryker restore all

		if (this.#cmsEdition !== "core" && (this.#itemData.item_type === "template" || this.#itemData.item_type === "playlist"))
			this.#copyItemAction = this.#playlistItem.querySelector('.copy-item');
		else
			this.#playlistItem.querySelector('.copy-item').remove();

		this.#deleteItemAction = this.#playlistItem.querySelector('.delete-item');
	}


}