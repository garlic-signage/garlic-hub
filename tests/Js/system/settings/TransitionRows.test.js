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

import {assertEquals}   from "@std/assert";
import {createDom}      from "@support/dom.js";
import {TransitionRows} from "@js/system/settings/TransitionRows.js";

// the rows of templates/generic/transition_row.mustache
const row = (key, type, checked = '') => `<tr class="transition-row">
	<td><input type="radio" name="default" value="${key}" ${checked}></td>
	<td><input type="hidden" name="transitions[${key}][id]" value=""><input type="text" name="transitions[${key}][name]" value=""></td>
	<td><select class="transition-type" name="transitions[${key}][type]">
		${['fade', 'fadeColor', 'barWipe'].map(option => `<option value="${option}" ${option === type ? 'selected' : ''}></option>`).join('')}
	</select></td>
	<td><select name="transitions[${key}][direction]" data-type="barWipe"><option value="leftToRight"></option></select></td>
	<td><input type="color" name="transitions[${key}][color]" data-type="fadeColor"></td>
	<td><button type="button" class="remove-transition"></button></td></tr>`;

function createPage(rows = '')
{
	const dom = createDom(`<form id="transitionsForm"><table><tbody id="transitionRows"><tr><td><input type="radio" id="transitionNone" name="default" value=""></td></tr>${rows}</tbody></table>
		<template id="transitionRow">${row('new', 'fade')}</template><button type="button" id="addTransition"></button></form>`);
	// linkedom does not focus
	Object.getPrototypeOf(dom.document.createElement('input')).focus ??= () => {};
	const form = dom.document.getElementById('transitionsForm');
	new TransitionRows(form).init();

	return {
		form,
		rows:     () => [...form.querySelectorAll('#transitionRows .transition-row')],
		disabled: (element) => [...element.querySelectorAll('[data-type]')].map(field => field.disabled),
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

Deno.test('only a wipe has a direction and only a fade through a color has a color', () =>
{
	using page = createPage(row('1', 'fade') + row('2', 'fadeColor') + row('3', 'barWipe'));
	assertEquals(page.rows().map(page.disabled), [[true, true], [true, false], [false, true]]);

	const type = page.rows()[0].querySelector('.transition-type');
	type.value = 'barWipe';
	type.dispatchEvent(new Event('change'));
	assertEquals(page.disabled(page.rows()[0]), [false, true]);
});

Deno.test('every new transition has names of its own', () =>
{
	using page = createPage(row('1', 'fade'));
	page.form.querySelector('#addTransition').click();
	page.form.querySelector('#addTransition').click();

	assertEquals(page.rows().map(element => element.querySelector('[type="text"]').getAttribute('name')), ['transitions[1][name]', 'transitions[new1][name]', 'transitions[new2][name]']);
	assertEquals(page.rows().map(element => element.querySelector('[name="default"]').getAttribute('value')), ['1', 'new1', 'new2']);
	assertEquals(page.disabled(page.rows()[1]), [true, true]);
});

Deno.test('a removed default leaves none as default', () =>
{
	using page = createPage(row('1', 'fade') + row('2', 'fade', 'checked'));
	const none = page.form.querySelector('#transitionNone');

	page.rows()[0].querySelector('.remove-transition').click();
	assertEquals([page.rows().length, none.checked], [1, false]);
	page.rows()[0].querySelector('.remove-transition').click();
	assertEquals([page.rows().length, none.checked], [0, true]);
});
