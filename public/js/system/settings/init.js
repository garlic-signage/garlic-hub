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
import {PageTabs} from "../../core/PageTabs.js";
import {TransitionRows} from "./TransitionRows.js";

/**
 * The settings page: every tab is a form which is sent to the server. A setting which depends on a switch
 * is greyed out while the switch is off or greyed out itself (audit log -> scheduler), one which depends on an
 * option of a select while another option is chosen.
 */
document.addEventListener("DOMContentLoaded", function()
{
	const page = document.getElementById("systemSettings");
	PageTabs.init(page);

	const transitionsForm = document.getElementById("transitionsForm");
	if (transitionsForm !== null)
		new TransitionRows(transitionsForm).init();

	const dependents = [...page.querySelectorAll("[data-depends-on]:not([data-depends-on=''])")];
	const update     = () =>
	{
		// in the order of the page: a switch is updated before the settings which depend on it
		for (const setting of dependents)
		{
			const toggle = document.getElementById(setting.dataset.dependsOn);
			if (toggle !== null)
				setting.disabled = toggle.disabled || !(setting.dataset.dependsOption ? toggle.value === setting.dataset.dependsOption : toggle.checked);
		}
	};

	page.addEventListener("change", update);
});
