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
import {DesignForm}        from "./DesignForm.js";
import {PlayerIdPreview}   from "./PlayerIdPreview.js";
import {FetchClient}       from "../../core/FetchClient.js";
import {MediaFactory}      from "../../mediapool/media/MediaFactory.js";
import {MediaService}      from "../../mediapool/media/MediaService.js";
import {MediaSelector}     from "../../mediapool/selector/MediaSelector.js";
import {MediaSelectorView} from "../../mediapool/selector/MediaSelectorView.js";
import {TreeViewElements}  from "../../mediapool/treeview/TreeViewElements.js";
import {WunderbaumWrapper} from "../../mediapool/treeview/WunderbaumWrapper.js";

document.addEventListener("DOMContentLoaded", function()
{
	const mediaSelector = new MediaSelector(
		new WunderbaumWrapper(new TreeViewElements()),
		new MediaService(new FetchClient()),
		new MediaSelectorView(new MediaFactory(document.getElementById("mediaTemplate")))
	);
	const form = document.querySelector("#systemDesign form");
	new PlayerIdPreview(form).init();
	new DesignForm(form, document.getElementById("mediaSelectorDialog"), mediaSelector).init();
});
