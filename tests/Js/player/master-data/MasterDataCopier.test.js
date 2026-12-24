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
import {assertEquals}      from "@std/assert";
import {createDom}         from "@support/dom.js";
import {MasterDataCopier}  from "@js/player/master-data/MasterDataCopier.js";

const PAGE = `
	<input type="hidden" id="copy_player" value="" data-copied="Copied, not saved"><button id="copy_owner_button"></button><button id="copy_location_button"></button>
	<input id="owner_company" value="Old company"><input id="location_city" value="Old city">
	<textarea id="location_description">Old place</textarea>`;

const ANSWER = {
	success: true, owner: {UID: 3, username: 'bernd'},
	master_data: {owner_company: 'Kaffee & Co', location_city: '', location_description: 'Eingang'}
};

function createPage(answer, withOwner = true)
{
	const dom     = createDom(PAGE);
	const calls   = [];
	const hidden  = dom.document.getElementById('copy_player');
	const owner   = withOwner ? {setInputFields: (id, name) => calls.push(['owner', id, name])} : null;

	new MasterDataCopier(
		{fetchMasterData: async (playerId) => { calls.push(['fetch', playerId]); return answer; }},
		{getHiddenIdElement: () => hidden},
		owner,
		{showError: (message) => calls.push(['error', message]), showSuccess: (message) => calls.push(['success', message])}
	).init();

	return {
		calls,
		value: (id) => dom.document.getElementById(id).value,
		copyFrom: async (playerId, section = 'owner') =>
		{
			hidden.value = playerId;
			dom.document.getElementById(`copy_${section}_button`).dispatchEvent(new Event('click'));
			await new Promise(resolve => setTimeout(resolve, 0));
		},
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

Deno.test('the owner of the chosen player goes into the form, the location stays', async () =>
{
	using page = createPage(ANSWER);

	await page.copyFrom('7');

	assertEquals(page.calls, [['fetch', '7'], ['owner', 3, 'bernd'], ['success', 'Copied, not saved']]);
	assertEquals(['owner_company', 'location_city', 'location_description'].map(page.value), ['Kaffee & Co', 'Old city', 'Old place']);
});

Deno.test('the location goes into the form, empty fields too, the owner stays', async () =>
{
	using page = createPage(ANSWER);

	await page.copyFrom('7', 'location');

	assertEquals(page.calls, [['fetch', '7'], ['success', 'Copied, not saved']]);
	assertEquals(['owner_company', 'location_city', 'location_description'].map(page.value), ['Old company', '', 'Eingang']);
});

Deno.test('a user without the field of the owner gets the other data', async () =>
{
	using page = createPage(ANSWER, false);

	await page.copyFrom('7');

	assertEquals(page.calls, [['fetch', '7'], ['success', 'Copied, not saved']]);
	assertEquals(page.value('owner_company'), 'Kaffee & Co');
});

Deno.test('an error is shown and the form stays as it is', async () =>
{
	using page = createPage({success: false, error_message: 'Not allowed'});

	await page.copyFrom('7');

	assertEquals(page.calls.at(-1), ['error', 'Not allowed']);
	assertEquals(page.value('owner_company'), 'Old company');
});

Deno.test('without a chosen player nothing happens', async () =>
{
	using page = createPage(ANSWER);

	await page.copyFrom('');

	assertEquals(page.calls, []);
	assertEquals(page.value('owner_company'), 'Old company');
});
