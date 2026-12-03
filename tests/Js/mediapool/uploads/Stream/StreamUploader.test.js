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

import {assertEquals}    from "@std/assert";
import {stub}            from "@std/testing/mock";
import {createDom}       from "@support/dom.js";
import {FakeFetchClient} from "@support/FakeFetchClient.js";
import {StreamElements}  from "@js/mediapool/uploads/Stream/StreamElements.js";
import {StreamUploader}  from "@js/mediapool/uploads/Stream/StreamUploader.js";
import {UploadedMedia}   from "@js/mediapool/uploads/UploadedMedia.js";

// the tab of templates/mediapool/overview.mustache and the flash messages of the layout
const PAGE = `
	<meta name="csrf-token" content="the-token">
	<template id="flashMessageTemplate">
		<div class="message-bar"><span></span><button class="close-button"></button></div>
	</template>
	<section class="tab-content" id="streamTab">
		<form id="streamForm">
			<input type="text" id="streamNameField" name="stream_name" required>
			<input type="url" id="streamUrlField" name="stream_url" required>
			<input type="checkbox" id="streamUseAuth" name="stream_use_auth">
			<fieldset id="streamAuthFieldset">
				<input type="text" id="streamUsername" name="stream_auth_username" required>
				<input type="password" id="streamPassword" name="stream_auth_password" required>
			</fieldset>
		</form>
		<button id="startStreamUpload" class="upload-button">Start</button>
	</section>`;

const STREAM_URL = 'rtsp://camera.example.com:554/lobby';

class FakeDirectoryView
{
	nodeId = 5;

	getActiveNodeId()
	{
		return this.nodeId;
	}
}

class FakeUploaderDialog
{
	calls = [];

	disableActions() { this.calls.push('disableActions'); }
	enableActions()  { this.calls.push('enableActions'); }
}

/**
 * The fields the browser validates and sends: not the ones of a disabled fieldset.
 */
function activeFields(form)
{
	return [...form.querySelectorAll('input')].filter(input => !input.closest('fieldset')?.disabled);
}

/**
 * The FormData of Deno does not read forms.
 */
class FormDataOfForm extends FormData
{
	constructor(form)
	{
		super();
		for (const input of activeFields(form))
		{
			if (input.type !== 'checkbox')
				this.append(input.name, input.value);
			else if (input.checked)
				this.append(input.name, 'on');
		}
	}
}

/**
 * linkedom has no validation and no reset: the form gets both like in the browser, required fields only.
 */
function addFormMethods(form)
{
	form.checkValidity = () =>
	{
		const isValid = activeFields(form).every(input => !input.hasAttribute('required') || input.value !== '');
		if (!isValid)
			form.dispatchEvent(new Event('invalid'));
		return isValid;
	};
	form.reset = () =>
	{
		for (const input of form.querySelectorAll('input'))
		{
			input.value   = '';
			input.checked = false;
		}
	};
}

function createPage(answer = {success: true, media_id: 'abc'})
{
	const dom      = createDom(PAGE);
	const elements = new StreamElements();
	addFormMethods(elements.streamForm);
	const client   = new FakeFetchClient(answer);
	const dialog   = new FakeUploaderDialog();
	const view     = new FakeDirectoryView();
	const original = globalThis.FormData;
	globalThis.FormData = FormDataOfForm;
	new StreamUploader(elements, view, dialog, client);
	UploadedMedia.take(); // the list is static, no ids of another test

	return {
		document: dom.document, elements, client, dialog, view,
		button: elements.startFileUpload,
		[Symbol.dispose]: () =>
		{
			globalThis.FormData = original;
			dom[Symbol.dispose]();
		}
	};
}

function type(page, field, text)
{
	field.value = text;
	page.elements.streamForm.dispatchEvent(new Event('input'));
}

function describeStream(page)
{
	type(page, page.elements.streamNameField, 'Lobby');
	type(page, page.elements.streamUrlField, STREAM_URL);
}

function useAuth(page, checked)
{
	page.elements.streamUseAuthCheckbox.checked = checked;
	page.elements.streamUseAuthCheckbox.dispatchEvent(new Event('change'));
}

function describeCredentials(page)
{
	useAuth(page, true);
	type(page, page.elements.streamUsernameField, 'admin');
	type(page, page.elements.streamPasswordField, 'secret');
}

async function clickStart(page)
{
	page.button.dispatchEvent(new Event('click'));
	await new Promise(resolve => setTimeout(resolve, 0));
}

function messages(page)
{
	return [...page.document.querySelectorAll('body > .message-bar--error span')].map(span => span.textContent);
}

Deno.test('the upload and the credentials start disabled', () =>
{
	using page = createPage();

	assertEquals(page.button.disabled, true);
	assertEquals(page.elements.streamAuthFieldset.disabled, true);
});

Deno.test('only a complete form enables the upload', () =>
{
	using page = createPage();

	type(page, page.elements.streamNameField, 'Lobby');
	assertEquals(page.button.disabled, true);

	type(page, page.elements.streamUrlField, STREAM_URL);
	assertEquals(page.button.disabled, false);

	type(page, page.elements.streamNameField, '');
	assertEquals(page.button.disabled, true);
});

Deno.test('with authentication the credentials are needed, too', () =>
{
	using page = createPage();
	describeStream(page);

	useAuth(page, true);
	assertEquals(page.elements.streamAuthFieldset.disabled, false);
	assertEquals(page.button.disabled, true);

	describeCredentials(page);
	assertEquals(page.button.disabled, false);

	type(page, page.elements.streamPasswordField, '');
	useAuth(page, false);
	assertEquals(page.elements.streamAuthFieldset.disabled, true);
	assertEquals(page.button.disabled, false);
});

Deno.test('the stream is sent into the active folder', async () =>
{
	using page = createPage();
	describeStream(page);

	await clickStart(page);

	assertEquals(page.client.requests.length, 1);
	const {url, options} = page.client.requests[0];
	assertEquals(url, '/async/mediapool/uploadStreamUrl');
	assertEquals(options.method, 'POST');
	assertEquals(Object.fromEntries(options.body), {
		stream_name: 'Lobby', stream_url: STREAM_URL, node_id: '5', csrf_token: 'the-token'
	});
	assertEquals(page.dialog.calls, ['disableActions', 'enableActions']);
	// a stream has no image for the tagging after the upload
	assertEquals(UploadedMedia.take(), []);
});

Deno.test('the credentials are sent with authentication', async () =>
{
	using page = createPage();
	describeStream(page);
	describeCredentials(page);

	await clickStart(page);

	const {body} = page.client.requests[0].options;
	assertEquals(body.get('stream_use_auth'), 'on');
	assertEquals(body.get('stream_auth_username'), 'admin');
	assertEquals(body.get('stream_auth_password'), 'secret');
});

Deno.test('after the upload the form is empty and disabled like at the start', async () =>
{
	using page = createPage();
	describeStream(page);
	describeCredentials(page);

	await clickStart(page);

	assertEquals(page.elements.streamUrlField.value, '');
	assertEquals(page.elements.streamPasswordField.value, '');
	assertEquals(page.elements.streamAuthFieldset.disabled, true);
	assertEquals(page.button.disabled, true);
	assertEquals(messages(page), []);
});

Deno.test('an incomplete form is not sent', async () =>
{
	using page = createPage();
	type(page, page.elements.streamNameField, 'Lobby');

	await clickStart(page);

	assertEquals(page.client.requests, []);
});

Deno.test('a refused stream shows the reason and stays for a correction', async () =>
{
	using page = createPage({success: false, error_message: 'The stream URL is not valid.'});
	describeStream(page);

	await clickStart(page);

	assertEquals(messages(page), ['The stream URL is not valid.']);
	assertEquals(page.elements.streamUrlField.value, STREAM_URL);
	assertEquals(page.button.disabled, false);
	assertEquals(page.dialog.calls, ['disableActions', 'enableActions']);
});

Deno.test('a failed request shows the error and keeps the stream, too', async () =>
{
	using page = createPage(new Error('Timeout: Server did not respond.'));
	describeStream(page);

	await clickStart(page);

	assertEquals(messages(page), ['Timeout: Server did not respond.']);
	assertEquals(page.elements.streamUrlField.value, STREAM_URL);
	assertEquals(page.dialog.calls, ['disableActions', 'enableActions']);
});

Deno.test('without an active folder nothing is sent', async () =>
{
	using page      = createPage();
	using alertStub = stub(globalThis, 'alert');
	page.view.nodeId = 0;
	describeStream(page);

	await clickStart(page);

	assertEquals(alertStub.calls[0].args, ['Choose a directory first.']);
	assertEquals(page.client.requests, []);
	assertEquals(page.elements.streamUrlField.value, STREAM_URL);
});
