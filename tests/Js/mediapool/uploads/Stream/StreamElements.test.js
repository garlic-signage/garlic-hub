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

import {assertSameElement, createDom} from "@support/dom.js";
import {StreamElements}               from "@js/mediapool/uploads/Stream/StreamElements.js";

// the tab of templates/mediapool/overview.mustache
const PAGE = `
	<section class="tab-content" id="streamTab">
		<form id="streamForm">
			<input type="text" id="streamNameField">
			<input type="url" id="streamUrlField">
			<input type="checkbox" id="streamUseAuth">
			<fieldset id="streamAuthFieldset">
				<input type="text" id="streamUsername">
				<input type="password" id="streamPassword">
			</fieldset>
		</form>
		<button id="startStreamUpload" class="upload-button">Start</button>
	</section>`;

const IDS = {
	streamForm:            'streamForm',
	streamNameField:       'streamNameField',
	streamUrlField:        'streamUrlField',
	streamUseAuthCheckbox: 'streamUseAuth',
	streamAuthFieldset:    'streamAuthFieldset',
	streamUsernameField:   'streamUsername',
	streamPasswordField:   'streamPassword',
	startFileUpload:       'startStreamUpload'
};

Deno.test('the elements of the tab are read from the page', () =>
{
	using dom = createDom(PAGE);

	const elements = new StreamElements();

	for (const [name, id] of Object.entries(IDS))
		assertSameElement(elements[name], dom.document.getElementById(id));
});

Deno.test('without a page the elements are null', () =>
{
	using _dom = createDom('');

	const elements = new StreamElements();

	for (const name of Object.keys(IDS))
		assertSameElement(elements[name], null);
});
