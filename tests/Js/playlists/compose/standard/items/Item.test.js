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


import {assertEquals}                 from "@std/assert";
import {assertSameElement, createDom} from "@support/dom.js";
import {Item}                         from "@js/playlists/compose/standard/items/Item.js";

// the item template of templates/playlists/compose.mustache, the export button and the flash messages of the layout
function page(edition = 'core')
{
	return `
	<input type="hidden" id="cms_edition" value="${edition}">
	<button id="playerExport" data-release="0"><span class="label">Export</span></button>
	<template id="flashMessageTemplate">
		<div class="message-bar"><span></span><button class="close-button"><i>&times;</i></button></div>
	</template>
	<template id="playlistItemTemplate">
		<li class="playlist-item" draggable="true" id="">
			<img class="thumbnail" src="" alt="" />
			<div class="properties">
				<div class="actions" data-item-id="">
					<span class="item-duration">00:00:00</span>
					<button class="bi bi-eye item-preview"></button>
					<a class="bi bi-link link-playlist button"></a>
					<button class="bi bi-alarm conditional-play"></button>
					<button class="bi bi-lightning edit-trigger"></button>
					<button class="bi bi-pencil edit-widget"></button>
					<a class="bi bi-pencil edit-template button"></a>
					<button class="bi bi-gear edit-settings"></button>
					<button class="bi bi-copy copy-item"> </button>
					<button class="bi bi-trash delete-item"></button>
				</div>
				<p class="item-name"></p>
			</div>
		</li>
	</template>
	<ul id="playlist"></ul>`;
}

function itemData(changes = {})
{
	return {
		item_id: 12, item_name: 'Lobby', item_type: 'mediapool', item_duration: 75, file_resource: 'abc',
		mimetype: 'image/jpeg', content_data: '', conditional: '', begin_trigger: '',
		urls: {thumbnail: '/thumb/abc.jpg'},
		...changes
	};
}

/**
 * Answers editItem with the saved value, or with the answer set by the test.
 */
class FakeItemsService
{
	calls          = [];
	editAnswer     = null;
	defaultSeconds = {success: true, item: {default_duration: 15}};
	/** a promise the save waits for, to see what happens meanwhile */
	editWait       = null;
	/** a promise the default duration waits for */
	defaultWait    = null;

	async editItem(id, name, value)
	{
		this.calls.push(['editItem', id, name, value]);
		if (this.editWait !== null)
			await this.editWait;
		return this.editAnswer ?? {success: true, data: Number(value)};
	}

	async fetchDefaultSeconds(id)
	{
		this.calls.push(['fetchDefaultSeconds', id]);
		if (this.defaultWait !== null)
			await this.defaultWait;
		return this.defaultSeconds;
	}
}

/**
 * The editors of conditional play, trigger and widget: fetch answers with the set result, the dialog is recorded.
 */
class FakeEditorFactory
{
	created = [];
	answer  = {success: true};

	create()
	{
		const factory = this;
		const editor  = {
			calls: [],
			async fetch(itemId)            { this.calls.push(['fetch', itemId]); return factory.answer; },
			async fetchBeginTrigger(itemId) { this.calls.push(['fetchBeginTrigger', itemId]); return factory.answer; },
			initDialog(...args)            { this.calls.push(['initDialog', ...args]); }
		};
		this.created.push(editor);
		return editor;
	}
}

function createItem(changes = {}, {edition = 'core', master = false} = {})
{
	const dom      = createDom(page(edition));
	const service  = new FakeItemsService();
	const widgets  = new FakeEditorFactory();
	const plays    = new FakeEditorFactory();
	const triggers = new FakeEditorFactory();
	const settings = new FakeEditorFactory();
	const metrics  = [];
	const item     = new Item(itemData(changes), service, widgets, plays, triggers, settings);
	item.onMetricsChanged = (playlistMetrics) => metrics.push(playlistMetrics);
	item.belongsToMasterPlaylist = master;
	dom.document.getElementById('playlist').appendChild(item.buildItemElement());

	return {
		document: dom.document, service, widgets, plays, triggers, settings, metrics, item,
		element: dom.document.getElementById('itemId-12'),
		find: (selector) => dom.document.querySelector('#itemId-12 ' + selector),
		[Symbol.dispose]: () => dom[Symbol.dispose]()
	};
}

async function fire(element, type, properties = {})
{
	const event = new Event(type, {bubbles: true, cancelable: true});
	Object.assign(event, properties);
	element.dispatchEvent(event);
	await new Promise(resolve => setTimeout(resolve, 0));
	return event;
}

function errors(page)
{
	return [...page.document.querySelectorAll('.message-bar span')].map(span => span.textContent);
}

function isNotified(page)
{
	return page.document.getElementById('playerExport').classList.contains('notify-save');
}

function actions(page)
{
	return [...page.find('.actions').children].filter(element => element.tagName !== 'SPAN').map(element => element.className.split(' ')[2]);
}

Deno.test('the item shows its thumbnail, name and duration', () =>
{
	using page = createItem();

	assertEquals(page.element.dataset.mediaId, 'abc');
	assertEquals([page.find('img').getAttribute('src'), page.find('img').getAttribute('alt')], ['/thumb/abc.jpg', 'Lobby']);
	assertEquals(page.find('.item-name').textContent, 'Lobby');
	assertEquals([page.find('.item-duration').textContent, page.find('.item-duration').dataset.seconds], ['00:01:15', '75']);
	assertEquals(page.find('.actions').getAttribute('data-item-id'), '12');
});

Deno.test('a medium of the core edition has preview, conditional play, settings and delete', () =>
{
	using page = createItem();

	assertEquals(actions(page), ['item-preview', 'conditional-play', 'edit-settings', 'delete-item']);
	assertSameElement(page.item.previewAction, page.find('.item-preview'));
	assertSameElement(page.item.conditionalPlayAction, page.find('.conditional-play'));
	assertSameElement(page.item.deleteItemAction, page.find('.delete-item'));
	assertSameElement(page.item.editTriggerAction, null);
	assertSameElement(page.item.editSettingsAction, page.find('.edit-settings'));
	assertSameElement(page.item.copyItemAction, null);
});

Deno.test('a nested playlist links to its composer', () =>
{
	using page = createItem({item_type: 'playlist', file_resource: '9'});

	assertEquals(page.find('.link-playlist').getAttribute('href'), '/playlists/compose/9');
	assertSameElement(page.item.linkPlaylistAction, page.find('.link-playlist'));
	assertEquals(page.find('.item-name').hasAttribute('contenteditable'), false);
});

Deno.test('a template links to the composer of the item', () =>
{
	using page = createItem({item_type: 'template'});

	assertEquals(page.find('.edit-template').getAttribute('href'), '/playlist-item/composer/12');
	assertSameElement(page.item.editTemplateAction, page.find('.edit-template'));
});

Deno.test('the trigger is only in a master playlist', () =>
{
	{
		using page = createItem({}, {master: true});
		assertEquals(actions(page), ['item-preview', 'conditional-play', 'edit-trigger', 'edit-settings', 'delete-item']);
	}
	{
		using page = createItem({}, {master: false});
		assertEquals(actions(page).includes('edit-trigger'), false);
	}
});

Deno.test('conditional play and trigger with values are marked', () =>
{
	for (const [value, marked] of [['', false], ['a:0:{}', false], [undefined, false], ['a:1:{s:4:"date";}', true]])
	{
		using page = createItem({conditional: value, begin_trigger: value}, {master: true});

		assertEquals(page.find('.conditional-play').classList.contains('icon-values-setted'), marked, String(value));
		assertEquals(page.find('.edit-trigger').classList.contains('icon-values-setted'), marked, String(value));
	}
});

Deno.test('the settings are marked when one is set, a disabled item is dimmed', () =>
{
	for (const [flags, properties, marked, disabled] of [
		[undefined, undefined, false, false], [0, '', false, false], [0, 'a:0:{}', false, false],
		[4, '', true, false], [0, 'a:1:{s:3:"fit";}', true, false], [1, '', true, true], [3, '', true, true]])
	{
		using page = createItem({flags, properties});

		assertEquals(page.find('.edit-settings').classList.contains('icon-values-setted'), marked, flags + String(properties));
		assertEquals(page.element.classList.contains('disabled'), disabled, String(flags));
	}
});

Deno.test('saved settings change the item and the metrics of the playlist', async () =>
{
	using page = createItem({flags: 0, properties: ''});

	await fire(page.find('.edit-settings'), 'click');
	const [settings] = page.settings.created;
	assertEquals(settings.calls[0], ['fetch', 12]);
	settings.calls[1][1]({flags: 1, properties: '', playlist_metrics: {duration: 5}});

	assertEquals(page.element.classList.contains('disabled'), true);
	assertEquals(page.find('.edit-settings').classList.contains('icon-values-setted'), true);
	assertEquals(page.metrics, [{duration: 5}]);

	settings.calls[1][1]({flags: 0, properties: '', playlist_metrics: {duration: 15}});
	assertEquals(page.element.classList.contains('disabled'), false);
	assertEquals(page.find('.edit-settings').classList.contains('icon-values-setted'), false);
});

Deno.test('settings which could not be loaded show the error and no dialog', async () =>
{
	using page = createItem();
	page.settings.answer = {success: false, error_message: 'Not allowed'};

	await fire(page.find('.edit-settings'), 'click');

	assertEquals(errors(page), ['Not allowed']);
	assertEquals(page.settings.created[0].calls.length, 1);
});

Deno.test('an item locked by an admin can only be looked at and moved', async () =>
{
	{
		using page = createItem({is_locked: true, flags: 3, mimetype: 'application/widget', content_data: 'a:1:{}'}, {master: true});

		assertEquals(actions(page), ['item-preview']);
		assertEquals([page.item.deleteItemAction === null, page.item.editSettingsAction === null], [true, true]);
		assertEquals(page.find('.item-name').hasAttribute('contenteditable'), false);
		assertEquals(page.element.getAttribute('draggable'), 'true');
		assertEquals(page.element.classList.contains('disabled'), true);
		await fire(page.find('.item-duration'), 'click');
		assertSameElement(page.find('.item-duration-input'), null);
	}
	{
		using page = createItem({is_locked: true, item_type: 'playlist', file_resource: '9'});
		assertEquals(actions(page), ['item-preview', 'link-playlist']);
	}
});

Deno.test('a widget with content data can be edited', () =>
{
	{
		using page = createItem({mimetype: 'application/widget', content_data: 'a:1:{}'});
		assertSameElement(page.item.editWidgetAction, page.find('.edit-widget'));
	}
	{
		using page = createItem({mimetype: 'application/widget', content_data: ''});
		assertSameElement(page.item.editWidgetAction, null);
		assertSameElement(page.find('.edit-widget'), null);
	}
});

Deno.test('the other editions have settings and copy nested playlists and templates', () =>
{
	{
		using page = createItem({item_type: 'template'}, {edition: 'enterprise'});
		assertSameElement(page.item.editSettingsAction, page.find('.edit-settings'));
		assertSameElement(page.item.copyItemAction, page.find('.copy-item'));
		assertEquals(page.find('.copy-item') === null, false);
		assertSameElement(page.item.conditionalPlayAction, null);
	}
	{
		using page = createItem({item_type: 'playlist', file_resource: '9'}, {edition: 'enterprise'});
		assertEquals(page.find('.copy-item') === null, false);
		assertSameElement(page.item.copyItemAction, page.find('.copy-item'));
	}
	{
		using page = createItem({item_type: 'mediapool'}, {edition: 'enterprise'});
		assertSameElement(page.item.copyItemAction, null);
		assertSameElement(page.find('.copy-item'), null);
	}
});

Deno.test('the core edition copies no nested playlists and no templates', () =>
{
	for (const type of ['template', 'playlist'])
	{
		using page = createItem({item_type: type, file_resource: '9'});
		assertSameElement(page.item.copyItemAction, null);
		assertSameElement(page.find('.copy-item'), null);
	}
});

Deno.test('an item is no part of a master playlist until it is told so: no trigger', () =>
{
	using dom   = createDom(page());
	const item  = new Item(itemData(), new FakeItemsService(), new FakeEditorFactory(), new FakeEditorFactory(), new FakeEditorFactory());
	dom.document.getElementById('playlist').appendChild(item.buildItemElement());

	assertSameElement(item.editTriggerAction, null);
	assertSameElement(dom.document.querySelector('.edit-trigger'), null);
});

Deno.test('only a widget with content data can be edited, not another medium with content data', () =>
{
	using page = createItem({mimetype: 'image/jpeg', content_data: 'a:1:{}'});

	assertSameElement(page.item.editWidgetAction, null);
	assertSameElement(page.find('.edit-widget'), null);
});

Deno.test('the other editions have no conditional play and no trigger, also in a master playlist', () =>
{
	using page = createItem({conditional: 'a:1:{s:4:"date";}'}, {edition: 'enterprise', master: true});

	// only whether they exist: a diff of elements would take minutes
	assertEquals([page.find('.conditional-play') === null, page.find('.edit-trigger') === null], [true, true]);
	assertEquals([page.item.conditionalPlayAction === null, page.item.editTriggerAction === null], [true, true]);
	assertEquals(actions(page), ['item-preview', 'edit-settings', 'delete-item']);
});

Deno.test('the editors of conditional play, trigger and widget open their dialog after loading', async () =>
{
	using page = createItem({mimetype: 'application/widget', content_data: 'a:1:{}'}, {master: true});

	await fire(page.find('.conditional-play'), 'click');
	await fire(page.find('.edit-trigger'), 'click');
	await fire(page.find('.edit-widget'), 'click');

	const [play]    = page.plays.created;
	const [trigger] = page.triggers.created;
	const [widget]  = page.widgets.created;
	assertEquals(play.calls[0], ['fetch', 12]);
	assertSameElement(play.calls[1][1], page.find('.conditional-play'));
	assertEquals(trigger.calls[0], ['fetchBeginTrigger', 12]);
	assertSameElement(trigger.calls[1][1], page.find('.edit-trigger'));
	assertEquals(widget.calls, [['fetch', 12], ['initDialog']]);
});

Deno.test('an editor which could not be loaded shows the error and no dialog', async () =>
{
	using page = createItem({mimetype: 'application/widget', content_data: 'a:1:{}'}, {master: true});
	for (const factory of [page.plays, page.triggers, page.widgets])
		factory.answer = {success: false, error_message: 'Not allowed'};

	await fire(page.find('.conditional-play'), 'click');
	await fire(page.find('.edit-trigger'), 'click');
	await fire(page.find('.edit-widget'), 'click');

	assertEquals(errors(page), ['Not allowed', 'Not allowed', 'Not allowed']);
	for (const factory of [page.plays, page.triggers, page.widgets])
		assertEquals(factory.created[0].calls.length, 1);
});

Deno.test('the name of a medium is saved with Enter', async () =>
{
	using page = createItem();
	const name = page.find('.item-name');
	assertEquals(name.contentEditable, true);

	await fire(name, 'focus');
	name.textContent = 'Hall';
	const enter = await fire(name, 'keydown', {key: 'Enter'});
	await fire(name, 'blur');

	assertEquals(enter.defaultPrevented, true);
	assertEquals(page.service.calls, [['editItem', 12, 'item_name', 'Hall']]);
	assertEquals(isNotified(page), true);
});

Deno.test('the name of a medium is saved when the field is left', async () =>
{
	using page = createItem();
	const name = page.find('.item-name');

	await fire(name, 'focus');
	name.textContent = 'Hall';
	await fire(name, 'blur');
	await fire(name, 'blur');

	assertEquals(page.service.calls, [['editItem', 12, 'item_name', 'Hall']]);
});

Deno.test('a name left without editing it is not saved', async () =>
{
	using page = createItem();

	await fire(page.find('.item-name'), 'blur');

	assertEquals(page.service.calls, []);
});

Deno.test('other keys do not save the name', async () =>
{
	using page = createItem();
	const name = page.find('.item-name');

	await fire(name, 'focus');
	await fire(name, 'keydown', {key: 'a'});

	assertEquals(page.service.calls, []);
});

/**
 * A click on the duration opens the field with the seconds and the button to reset them.
 */
async function openDuration(page)
{
	await fire(page.find('.item-duration'), 'click');
	return {field: page.find('.item-duration-input input'), reset: page.find('.duration-reset')};
}

Deno.test('a click on the duration opens a field with the seconds', async () =>
{
	using page = createItem();

	const {field, reset} = await openDuration(page);

	assertEquals([field.type, field.value], ['number', '75']);
	assertEquals(field.parentElement.tagName, 'SPAN');
	assertEquals([reset.tagName, [...reset.classList]], ['I', ['duration-reset', 'bi', 'bi-arrow-clockwise']]);
	assertSameElement(page.find('.item-duration'), null);
});

Deno.test('the duration is saved with Enter and shown again', async () =>
{
	using page = createItem();
	const {field} = await openDuration(page);

	field.value = '90';
	await fire(field, 'keydown', {key: 'Enter'});

	assertEquals(page.service.calls, [['editItem', 12, 'item_duration', '90']]);
	assertSameElement(page.find('.item-duration-input'), null);
	assertEquals([page.find('.item-duration').textContent, page.find('.item-duration').dataset.seconds], ['00:01:30', '90']);
	assertEquals(isNotified(page), true);
});

Deno.test('other keys in the duration field do not save it', async () =>
{
	using page = createItem();
	const {field} = await openDuration(page);

	await fire(field, 'keydown', {key: '9'});

	assertEquals(page.service.calls, []);
});

Deno.test('the reset asks once for the default duration while it is loading', async () =>
{
	using page   = createItem();
	const answer = Promise.withResolvers();
	page.service.defaultWait = answer.promise;
	const {reset} = await openDuration(page);

	await fire(reset, 'click');
	await fire(reset, 'click');
	answer.resolve();
	await new Promise(resolve => setTimeout(resolve, 0));

	assertEquals(page.service.calls.filter(call => call[0] === 'fetchDefaultSeconds').length, 1);
});

Deno.test('the duration is saved when the field is left', async () =>
{
	using page = createItem();
	const {field} = await openDuration(page);

	field.value = '30';
	await fire(field, 'blur');

	assertEquals(page.service.calls, [['editItem', 12, 'item_duration', '30']]);
	assertEquals(page.find('.item-duration').textContent, '00:00:30');
});

Deno.test('a duration which could not be saved shows the error and keeps the field', async () =>
{
	using page = createItem();
	page.service.editAnswer = {success: false, error_message: 'Too short'};
	const {field} = await openDuration(page);

	field.value = '0';
	await fire(field, 'blur');

	assertEquals(errors(page), ['Too short']);
	assertEquals(page.find('.item-duration-input input') !== null, true);
	assertEquals(isNotified(page), false);
});

Deno.test('the reset takes the default duration of the medium', async () =>
{
	using page = createItem();
	const {reset} = await openDuration(page);

	const mousedown = await fire(reset, 'mousedown');
	await fire(reset, 'click');

	assertEquals(mousedown.defaultPrevented, true);
	assertEquals(page.service.calls, [['fetchDefaultSeconds', 12], ['editItem', 12, 'item_duration', '15']]);
	assertEquals(page.find('.item-duration').textContent, '00:00:15');
});

Deno.test('a default duration which could not be loaded shows the error', async () =>
{
	using page = createItem();
	page.service.defaultSeconds = {success: false, error_message: 'Not found'};
	const {reset} = await openDuration(page);

	await fire(reset, 'click');

	assertEquals(errors(page), ['Not found']);
	assertEquals(page.service.calls, [['fetchDefaultSeconds', 12]]);
});

Deno.test('a field which leaves the page after Enter is not saved a second time by its blur', async () =>
{
	using page = createItem();
	const {field} = await openDuration(page);

	field.value = '90';
	await fire(field, 'keydown', {key: 'Enter'});
	// e.g. Chrome: the removed field loses its focus
	await fire(field, 'blur');

	assertEquals(page.service.calls, [['editItem', 12, 'item_duration', '90']]);
	assertEquals(errors(page), []);
});

Deno.test('after Enter without a blur the next duration is saved when its field is left', async () =>
{
	using page = createItem();
	// e.g. Firefox: the removed field gets no blur
	const first = await openDuration(page);
	first.field.value = '90';
	await fire(first.field, 'keydown', {key: 'Enter'});

	const second = await openDuration(page);
	second.field.value = '30';
	await fire(second.field, 'blur');

	assertEquals(page.service.calls.map(call => call[3]), ['90', '30']);
	assertEquals(page.find('.item-duration').textContent, '00:00:30');
	assertSameElement(page.find('.item-duration-input'), null);
});

Deno.test('the duration is saved once while its save is running', async () =>
{
	using page   = createItem();
	const answer = Promise.withResolvers();
	page.service.editWait = answer.promise;
	const {field} = await openDuration(page);

	field.value = '90';
	await fire(field, 'keydown', {key: 'Enter'});
	await fire(field, 'keydown', {key: 'Enter'});
	await fire(field, 'blur');
	answer.resolve();
	await new Promise(resolve => setTimeout(resolve, 0));

	assertEquals(page.service.calls, [['editItem', 12, 'item_duration', '90']]);
});

Deno.test('a duration which could not be saved can be saved again', async () =>
{
	using page = createItem();
	page.service.editAnswer = {success: false, error_message: 'Too short'};
	const {field} = await openDuration(page);
	field.value = '0';
	await fire(field, 'keydown', {key: 'Enter'});

	page.service.editAnswer = null;
	field.value = '20';
	await fire(field, 'keydown', {key: 'Enter'});

	assertEquals(page.service.calls.map(call => call[3]), ['0', '20']);
	assertEquals(page.find('.item-duration').textContent, '00:00:20');
});

Deno.test('after a failed reset the field can still be saved', async () =>
{
	using page = createItem();
	page.service.defaultSeconds = {success: false, error_message: 'Not found'};
	const {field, reset} = await openDuration(page);
	await fire(reset, 'click');

	field.value = '40';
	await fire(field, 'blur');

	assertEquals(page.service.calls, [['fetchDefaultSeconds', 12], ['editItem', 12, 'item_duration', '40']]);
	assertEquals(page.find('.item-duration').textContent, '00:00:40');
});
