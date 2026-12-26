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

export class PlaylistsProperties
{
	#playlistDuration = document.getElementById('playlistDuration');
	#totalItems       = document.getElementById('totalItems');
	#totalFilesize    = document.getElementById('totalFilesize');
	#toggleShuffle    = document.getElementById("toggleShuffle");
	#shufflePicking   = document.getElementById("shufflePicking");
	#fillDefault      = document.getElementById("fillDefault");
	#transition       = document.getElementById("transition");
	#playerExport     = document.getElementById("playerExport");
	#settingsButton   = document.getElementById("playlistSettings");
	#settingsDialog   = document.getElementById("playlistSettingsDialog");
	#settingsError    = document.getElementById("playlistSettingsError");
	// as they are stored, the fields of the dialog can differ
	#settings         = {shuffle: 0, shuffle_picking: 0, fill_default: "", transition: ""};
	#countItems       = 0;
	#playlistsService = null;
	#flashMessageHandler = null;
	#lang             = null;

	constructor(playlistsService, flashMessageHandler, lang)
	{
		this.#playlistsService = playlistsService;
		this.#flashMessageHandler = flashMessageHandler;
		this.#lang = lang;
	}

	init(playlistId)
	{
		this.#settingsButton.addEventListener("click", () => this.#openSettings());
		this.#toggleShuffle.addEventListener("change", () => { this.#shufflePicking.disabled = !this.#toggleShuffle.checked; });
		for (const id of ["closePlaylistSettings", "cancelPlaylistSettings"])
			document.getElementById(id).addEventListener("click", () => this.#settingsDialog.close());

		document.getElementById("playlistSettingsForm").addEventListener("submit", async (event) =>
		{
			event.preventDefault(); // stays open after an error
			await this.#saveSettings(playlistId);
		});
		this.initExport(playlistId);
	}

	/**
	 * Only the export button, the multizone editor has no other properties.
	 *
	 * @param playlistId
	 * @param {function(): Promise<boolean>} beforeExport false: nothing is exported
	 */
	initExport(playlistId, beforeExport = async () => true)
	{
		this.#playerExport.addEventListener('click', async () =>
		{
			if (!await beforeExport())
				return;

			if (PlaylistsProperties.#isRelease())
			{
				const result = await this.#sendSafe(() => this.#playlistsService.requestRelease(playlistId));
				if (result !== null)
					PlaylistsProperties.#showDone(lang.release_requested);
				return;
			}

			const result = await this.#sendSafe(() => this.#playlistsService.export(playlistId));
			if (result !== null)
				PlaylistsProperties.removeSave();
		});
	}

	/**
	 * A change: the export is due, or while the release is on, the request for it again.
	 */
	static notifySave()
	{
		const button = document.getElementById("playerExport");
		button.classList.add("notify-save");
		// a change of the admin: the playlist does not wait anymore
		PlaylistsProperties.#showWaiting(false);
		if (!PlaylistsProperties.#isRelease())
			return;

		button.disabled = false;
		button.querySelector(".label").textContent = lang.request_release;
	}

	static removeSave()
	{
		document.getElementById("playerExport").classList.remove("notify-save");
		PlaylistsProperties.#showWaiting(false);
	}

	setOptions(playlist)
	{
		this.#settings = {
			shuffle: Number(playlist.shuffle),
			shuffle_picking: Number(playlist.shuffle_picking),
			fill_default: playlist.fill_default,
			transition: playlist.transition
		};
		this.#showSettingsState();
		PlaylistsProperties.showExportState(playlist);
	}

	/**
	 * The state of the export button after the load.
	 */
	static showExportState(playlist)
	{
		// while the release is on, the button asks for it: the server knows whether this is done already,
		// or whether the admin released the playlist and nothing changed since
		if (PlaylistsProperties.#isRelease())
		{
			if (playlist.release_status === "ready")
				PlaylistsProperties.#showDone(lang.release_requested);
			else if (playlist.release_status === "released")
				PlaylistsProperties.#showDone(lang.released);
			else
				PlaylistsProperties.notifySave();
		}
		else if (playlist.export_time < playlist.last_update)
			PlaylistsProperties.notifySave();

		PlaylistsProperties.#showWaiting(playlist.release_status === "ready");
	}

	/**
	 * The user may not export: the button asks for the release.
	 */
	static #isRelease()
	{
		return document.getElementById("playerExport").dataset.release === "1";
	}

	/**
	 * Only the admin has the hint, and only while the release is on.
	 */
	static #showWaiting(waiting)
	{
		const hint = document.getElementById("releaseWaiting");
		if (hint !== null)
			hint.hidden = !waiting;
	}

	/**
	 * Nothing to ask for: the release waits or is done. A change asks again (see notifySave).
	 */
	static #showDone(label)
	{
		const button = document.getElementById("playerExport");
		PlaylistsProperties.removeSave();
		button.disabled = true;
		button.querySelector(".label").textContent = label;
	}

	display(playlistMetrics)
	{
		this.#playlistDuration.innerHTML = Utils.formatSecondsToTime(playlistMetrics.duration);
		this.#totalItems.innerHTML       = playlistMetrics.count_items;
		this.#totalFilesize.innerHTML    = Utils.formatBytes(playlistMetrics.filesize);

		this.#countItems                 = playlistMetrics.count_items;
	}

	#openSettings()
	{
		this.#showSettingsError("");
		this.#toggleShuffle.checked   = this.#settings.shuffle === 1;
		this.#shufflePicking.disabled = !this.#toggleShuffle.checked;
		this.#fillDefault.value       = this.#settings.fill_default;
		// a deleted transition is a cut
		this.#transition.value        = this.#hasTransition(this.#settings.transition) ? this.#settings.transition : "none";
		this.#buildPicking();
		this.#settingsDialog.showModal();
	}

	#hasTransition(id)
	{
		return [...this.#transition.querySelectorAll("option")].some(option => option.value === id);
	}

	/**
	 * The last choice is all: 0, so it stays all when items are added.
	 */
	#buildPicking()
	{
		const options = [];
		for (let i = 1; i < this.#countItems; i++)
			options.push([i, i.toString()]);
		options.push([0, this.#lang.picking_all]);

		this.#shufflePicking.replaceChildren(...options.map(([value, text]) =>
		{
			const option       = document.createElement("option");
			option.value       = value.toString();
			option.textContent = text;
			return option;
		}));
		const picking = this.#settings.shuffle_picking;
		// more than there are, when something is deleted
		this.#shufflePicking.value = (picking < this.#countItems ? picking : 0).toString();
	}

	async #saveSettings(playlistId)
	{
		const settings = {
			shuffle: this.#toggleShuffle.checked ? 1 : 0,
			shuffle_picking: Number(this.#shufflePicking.value),
			fill_default: this.#fillDefault.value,
			transition: this.#transition.value
		};
		// the flash messages are behind the dialog
		const result = await this.#sendSafe(() => this.#playlistsService.storeSettings(playlistId, settings), (message) => this.#showSettingsError(message));
		if (result === null)
			return;

		this.#settings = settings;
		this.#showSettingsState();
		this.display(result.playlist_metrics);
		PlaylistsProperties.notifySave();
		this.#settingsDialog.close();
	}

	#showSettingsError(message)
	{
		this.#settingsError.textContent = message;
		this.#settingsError.hidden      = message === "";
	}

	/**
	 * The gear has a colour when something is not the default, like the ones of the items.
	 */
	#showSettingsState()
	{
		this.#settingsButton.classList.toggle("icon-values-setted", this.#settings.shuffle === 1 || this.#settings.fill_default !== "" || this.#settings.transition !== "");
	}

	/**
	 * Sends the request and shows errors, as flash message if nothing else is given.
	 * Returns the result on success, otherwise null.
	 */
	async #sendSafe(request, showError = (message) => this.#flashMessageHandler.showError(message))
	{
		try
		{
			const result = await request();
			if (result.success === true)
				return result;

			showError(result.error_message);
		}
		catch (e)
		{
			showError(e.message);
		}

		return null;
	}
}
