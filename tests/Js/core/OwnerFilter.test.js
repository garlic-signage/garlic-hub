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
import {assertEquals} from "@std/assert";
import {createDom}    from "@support/dom.js";
import {OwnerFilter}  from "@js/core/OwnerFilter.js";

const FIELD = '<input id="UID_search" value="anna"><input type="hidden" id="UID" value="2"><datalist id="UID_suggestions"></datalist>';

Deno.test('a page without the field asks for no users', () =>
{
	using dom = createDom();
	const created = [];

	OwnerFilter.init({create: (...args) => created.push(args)});

	assertEquals(created, []);
});

Deno.test('the owner is searched in the users', () =>
{
	using dom = createDom();
	dom.document.body.innerHTML = FIELD;
	const calls = [];

	OwnerFilter.init({create: (...args) => { calls.push(args); return {initWithExistingFields: () => calls.push("init")}; }});

	assertEquals(calls, [["UID", "/async/users/find/"], "init"]);
});

Deno.test('a changed text is no longer the chosen user', () =>
{
	using dom = createDom();
	dom.document.body.innerHTML = FIELD;
	const hidden = dom.document.getElementById("UID");

	OwnerFilter.init({create: () => ({initWithExistingFields: () => {}, getHiddenIdElement: () => hidden})});
	assertEquals(hidden.value, "2");

	dom.document.getElementById("UID_search").dispatchEvent(new Event("input"));
	assertEquals(hidden.value, "");
});
