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
import {assertEquals}            from "@std/assert";
import {createDom}               from "@support/dom.js";
import {replaceGlobals}          from "@support/globals.js";
import {ContentUrlConfirmation}  from "@js/player/device-management/ContentUrlConfirmation.js";

const STORED = 'https://hub.example.com/smil-index';

/**
 * Sends the form with the url and tells the questions and whether the form was sent.
 */
async function submit(url, answer = true)
{
	using dom       = createDom(`<form data-content-url="${STORED}" data-confirm="Really?"><input name="content_url"></form>`);
	const questions = [];
	using _globals  = replaceGlobals({confirm: (question) => { questions.push(question); return answer; }});
	const form      = dom.document.querySelector('form');
	let   isSent    = false;
	const send      = () =>
	{
		const event = new Event('submit', {cancelable: true});
		form.dispatchEvent(event);
		if (!event.defaultPrevented)
			isSent = true;
	};
	form.requestSubmit = send;
	form.querySelector('input').value = url;
	new ContentUrlConfirmation(form);

	send();
	await new Promise(resolve => setTimeout(resolve, 0));

	return {questions, isSent};
}

Deno.test('a changed content url is sent after the question', async () =>
{
	assertEquals(await submit('https://other.example.com/'), {questions: ['Really?'], isSent: true});
});

Deno.test('a changed content url is not sent when the question is denied', async () =>
{
	assertEquals(await submit('https://other.example.com/', false), {questions: ['Really?'], isSent: false});
});

Deno.test('the stored url and an empty one need no question', async () =>
{
	assertEquals(await submit(STORED), {questions: [], isSent: true});
	assertEquals(await submit(''), {questions: [], isSent: true});
});
