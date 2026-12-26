<?php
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
declare(strict_types=1);

namespace Tests\Integration\Modules\Playlists\Controller;

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Modules\Playlists\Controller\ItemSettingsController;
use App\Modules\Playlists\Services\ConditionalPlayService;
use App\Modules\Playlists\Services\ItemsService;
use App\Modules\Playlists\Services\PlaylistVersionsService;
use App\Shared\Transitions\Transition;
use App\Shared\Transitions\TransitionList;
use App\Shared\Transitions\TransitionStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The settings of an item /async/playlists/item/settings: disabled, locked (admins only), loggable, scaling, alignment.
 */
#[Group('acl')]
class ItemSettingsControllerTest extends PlaylistsControllerTestCase
{
	private ItemSettingsController $controller;

	protected function setUp(): void
	{
		parent::setUp();
		$this->controller = $this->container->get(ItemSettingsController::class);
	}

	private function form(int $itemId): string
	{
		$answer = $this->json($this->controller->fetch($this->request('GET'), $this->newResponse(), ['item_id' => (string) $itemId]));

		return $answer['html'];
	}

	/**
	 * @param array<string,mixed> $settings
	 * @return array<string,mixed>
	 */
	private function save(int $itemId, array $settings): array
	{
		$response = $this->controller->save($this->request('PATCH', body: ['item_id' => $itemId] + $settings), $this->newResponse());
		$this->assertSuccess($response);

		return $this->json($response)['data'];
	}

	private function flags(int $itemId): int
	{
		return (int) $this->databaseValue('SELECT flags FROM playlists_items WHERE item_id = ?', $itemId);
	}

	/**
	 * @return array<string,array{int,int,list<string>}>
	 */
	public static function forms(): array
	{
		return [
			'an image'                    => [2, 1, ['disabled', 'loggable', 'fit', 'media_align', 'transition']],
			'a video'                     => [2, 2, ['disabled', 'loggable', 'fit', 'media_align', 'transition']],
			'a nested playlist'           => [2, 3, ['disabled']],
			'a pdf'                       => [2, 4, ['disabled', 'loggable', 'transition']],
			'an image for the admin'      => [1, 1, ['disabled', 'locked', 'loggable', 'fit', 'media_align', 'transition']],
			'a playlist for the admin'    => [1, 3, ['disabled', 'locked']],
		];
	}

	/**
	 * @param list<string> $expected
	 */
	#[DataProvider('forms')]
	public function testTheFormHasOnlyTheFieldsOfTheItemAndTheUser(int $UID, int $itemId, array $expected): void
	{
		$this->actingAs($UID);

		preg_match_all('/id="item_(\w+)"/', $this->form($itemId), $fields);

		static::assertSame($expected, $fields[1]);
	}

	public function testNothingIsSetAndTheDefaultsAreSelected(): void
	{
		$this->actingAs(1);

		$html = $this->form(1);

		static::assertStringNotContainsString('checked>', $html);
		static::assertStringContainsString('<option value="meetBest" selected>', $html);
		static::assertStringContainsString('<option value="center" selected>', $html);
	}

	public function testTheSettingsAreSavedAndComeBackWithTheForm(): void
	{
		$this->actingAs(1);

		$saved = $this->save(1, ['disabled' => true, 'locked' => true, 'loggable' => true, 'fit' => 'fill', 'media_align' => 'topLeft']);

		static::assertSame(7, $saved['flags']);
		static::assertSame(['fit' => 'fill', 'media_align' => 'topLeft'], unserialize($saved['properties']));
		// disabled: 4 items of 68 - 10 seconds, the file is still loaded
		static::assertSame(['count_items' => 4, 'count_owner_items' => 3, 'filesize' => 1170, 'duration' => 58, 'owner_duration' => 53], $saved['playlist_metrics']);
		static::assertSame($saved['properties'], $this->databaseValue('SELECT properties FROM playlists_items WHERE item_id = 1'));
		$html = $this->form(1);
		static::assertSame(3, substr_count($html, 'checked>'));
		static::assertStringContainsString('<option value="fill" selected>', $html);
		static::assertStringContainsString('<option value="topLeft" selected>', $html);

		static::assertSame(0, $this->save(1, ['disabled' => false, 'locked' => false, 'loggable' => false])['flags']);
	}

	/**
	 * The dialog always sends scaling and alignment: only a changed one belongs to the item.
	 */
	public function testAnUnchangedDefaultIsNotStored(): void
	{
		$this->actingAs(2);

		static::assertSame('', $this->save(1, ['loggable' => true, 'fit' => 'meetBest', 'media_align' => 'center'])['properties']);
		static::assertSame(['fit' => 'slice'], unserialize($this->save(1, ['fit' => 'slice', 'media_align' => 'center'])['properties']));
		static::assertSame(['fit' => 'meetBest'], unserialize($this->save(1, ['fit' => 'meetBest'])['properties']));
		static::assertSame(4, $this->flags(1));
	}

	public function testTheTransitionIsSavedAndGoesBackToTheOneOfThePlaylist(): void
	{
		$fade = Transition::create(3, ['name' => 'Soft & slow', 'type' => 'fade', 'duration' => 3]);
		static::assertNotNull($fade);
		$store = $this->container->get(TransitionStore::class);
		$store->save(new TransitionList([$fade], 0, 4));
		$this->actingAs(2);
		static::assertStringContainsString('<option value="" selected>', $this->form(1));

		$saved = $this->save(1, ['fit' => 'slice', 'transition' => '3']);
		static::assertEquals(['fit' => 'slice', 'transition' => '3'], unserialize($saved['properties']));
		static::assertStringContainsString('<option value="3" selected>Soft &amp; slow</option>', $this->form(1));

		// a missing field stays as it is
		static::assertSame($saved['properties'], $this->save(1, ['disabled' => false])['properties']);

		// deleted in the settings
		$store->save(new TransitionList([], 0, 4));
		static::assertStringContainsString('<option value="none" selected>', $this->form(1));

		static::assertEquals(['fit' => 'slice', 'transition' => 'none'], unserialize($this->save(1, ['transition' => 'none'])['properties']));
		static::assertSame(['fit' => 'slice'], unserialize($this->save(1, ['transition' => ''])['properties']));
	}

	/**
	 * A nested playlist has its own transition, audio shows nothing.
	 */
	public function testANestedPlaylistAndAudioHaveNoTransition(): void
	{
		$this->connection->executeStatement("UPDATE playlists_items SET mimetype = 'audio/mpeg' WHERE item_id = 2");
		$this->actingAs(2);

		foreach ([2, 3] as $itemId)
		{
			static::assertStringNotContainsString('item_transition', $this->form($itemId));
			static::assertSame('', $this->save($itemId, ['transition' => '3'])['properties']);
		}
	}

	public function testWhatTheItemOrTheUserMayNotHaveIsIgnored(): void
	{
		$this->actingAs(2);

		$saved = $this->save(3, ['disabled' => true, 'locked' => true, 'loggable' => true, 'fit' => 'fill', 'media_align' => 'topLeft']);

		static::assertSame([1, ''], [$saved['flags'], $saved['properties']]);
	}

	/**
	 * @return array<string,array{array<string,mixed>}>
	 */
	public static function invalidSettings(): array
	{
		return [
			'a switch as text'     => [['disabled' => '1']],
			'a lock as number'     => [['locked' => 1]],
			'an unknown scaling'   => [['fit' => 'stretch']],
			'a scaling as list'    => [['fit' => ['fill']]],
			'an unknown alignment' => [['media_align' => 'left']],
			'an unknown transition' => [['transition' => 'fade']],
			'a transition as list' => [['transition' => ['3']]],
			'an alignment as list' => [['media_align' => ['center']]],
		];
	}

	/**
	 * @param array<string,mixed> $settings
	 */
	#[DataProvider('invalidSettings')]
	public function testInvalidSettingsAreRejected(array $settings): void
	{
		$this->actingAs(1);

		$response = $this->controller->save($this->request('PATCH', body: ['item_id' => 1] + $settings), $this->newResponse());

		$this->assertError($response, 'Invalid settings.');
		static::assertSame(0, $this->flags(1));
	}

	public function testWithoutAnItemNothingIsLoadedOrSaved(): void
	{
		$this->actingAs(2);

		$this->assertError($this->controller->fetch($this->request('GET'), $this->newResponse(), []), 'Invalid item ID.');
		$this->assertError($this->controller->save($this->request('PATCH')->withParsedBody(null), $this->newResponse()), 'Invalid item ID.');
	}

	public function testAForeignItemCanNotBeChanged(): void
	{
		$this->actingAs(2);

		$this->expectException(AccessDeniedException::class);
		$this->controller->save($this->request('PATCH', body: ['item_id' => 6, 'disabled' => true]), $this->newResponse());
	}

	/**
	 * Bernds items have 11 seconds: with a limit of 5 the item of 8 seconds can not come back.
	 */
	public function testAnItemIsNotEnabledOverTheTimeLimit(): void
	{
		$this->connection->executeStatement('UPDATE playlists_items SET flags = 1 WHERE item_id = 7');
		$this->connection->executeStatement('UPDATE playlists SET time_limit = 5 WHERE playlist_id = 2');
		$this->actingAs(3);

		try
		{
			$this->controller->save($this->request('PATCH', body: ['item_id' => 7, 'disabled' => false]), $this->newResponse());
			static::fail('Expected a TranslatableModuleException');
		}
		catch (TranslatableModuleException $e)
		{
			static::assertSame('time_limit_exceeded', $e->getTranslationKey());
		}

		static::assertSame(1, $this->flags(7));
	}

	/**
	 * @return array<string,array{callable(self): mixed}>
	 */
	public static function changes(): array
	{
		return [
			'delete'           => [static fn(self $test) => $test->container->get(ItemsService::class)->delete(1, 1)],
			'rename'           => [static fn(self $test) => $test->container->get(ItemsService::class)->updateField(1, 'item_name', 'new')],
			'duration'         => [static fn(self $test) => $test->container->get(ItemsService::class)->updateItemDuration(1, 99)],
			'settings'         => [static fn(self $test) => $test->save(1, ['locked' => false, 'disabled' => true])],
			'conditional play' => [static fn(self $test) => $test->container->get(ConditionalPlayService::class)->saveConditionalPlay(1, [])],
			'older version'    => [static function (self $test): void {
				$test->connection->executeStatement("INSERT OR IGNORE INTO unit_versions (module, unit_id, version, UID, created_at, snapshot) VALUES ('playlists', '1', 1, 2, '2026-12-01 10:00:00', '{\"playlist\":{},\"items\":[]}')");
				$test->container->get(PlaylistVersionsService::class)->restoreVersion(1, 1);
			}]
		];
	}

	/**
	 * @param callable(self): mixed $change
	 */
	#[DataProvider('changes')]
	public function testALockedItemIsChangedOnlyByAnAdmin(callable $change): void
	{
		$this->connection->executeStatement('UPDATE playlists_items SET flags = 2 WHERE item_id = 1');
		$before = $this->connection->fetchAssociative('SELECT * FROM playlists_items WHERE item_id = 1');

		$this->actingAs(2);
		try
		{
			$change($this);
			static::fail('Expected an AccessDeniedException');
		}
		catch (AccessDeniedException $e)
		{
			static::assertSame('item_is_locked', $e->getTranslationKey());
		}
		static::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM playlists_items WHERE item_id = 1'));

		$this->actingAs(1);
		$change($this);
		static::assertNotSame($before, $this->connection->fetchAssociative('SELECT * FROM playlists_items WHERE item_id = 1'));
	}

	public function testALockedItemCanBeMovedAndIsMarkedForTheComposer(): void
	{
		$this->connection->executeStatement('UPDATE playlists_items SET flags = 2 WHERE item_id = 1');
		$service = $this->container->get(ItemsService::class);

		$this->actingAs(2);
		$service->updateItemOrder(1, [1 => '2', 2 => '1', 3 => '3', 4 => '4', 5 => '5']);
		static::assertSame([false, true, false, false, false], array_column($service->loadItemsByPlaylistIdForComposer(1)['items'], 'is_locked'));

		$this->actingAs(1);
		static::assertSame([false, false, false, false, false], array_column($service->loadItemsByPlaylistIdForComposer(1)['items'], 'is_locked'));
	}
}
