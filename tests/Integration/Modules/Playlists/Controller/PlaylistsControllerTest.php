<?php
/*
 garlic-hub: Digital Signage Management Platform

 Copyright (C) 2025 Nikolaos Sagiadinos <garlic@saghiadinos.de>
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
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Modules\Playlists\Controller\PlaylistsController;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;

/**
 * The playlist endpoints /async/playlists: delete, settings, zones of a multizone playlist and the search for playlists.
 */
#[Group('acl')]
class PlaylistsControllerTest extends PlaylistsControllerTestCase
{
	private PlaylistsController $controller;

	protected function setUp(): void
	{
		parent::setUp();
		$this->controller = $this->container->get(PlaylistsController::class);
		// a playlist which is not nested anywhere
		$this->connection->executeStatement("INSERT INTO playlists (playlist_id, UID, playlist_mode, playlist_name) VALUES (4, 2, 'master', 'Frei')");
	}

	/**
	 * @return array<string,mixed>
	 */
	private function rights(int $playlistId): array
	{
		return $this->json($this->controller->determineRights($this->request('GET', body: []), $this->newResponse(), ['playlist_id' => (string) $playlistId]));
	}

	public function testTheOwnerMayEditAndDeleteAFreePlaylistButNotShareIt(): void
	{
		$this->actingAs(2);

		static::assertSame(
			['success' => true, 'can_edit' => true, 'can_delete' => true, 'can_share' => false, 'can_version' => false, 'has_reports' => false, 'playlist_id' => 4, 'playlist_name' => 'Frei'],
			$this->rights(4)
		);
	}

	public function testTheAdminMayShareAPlaylist(): void
	{
		$this->actingAs(1);

		static::assertTrue($this->rights(4)['can_share']);
	}

	public function testAPlaylistInUseCanBeEditedButNotDeleted(): void
	{
		$this->actingAs(1);

		$rights = $this->rights(3);

		static::assertTrue($rights['can_edit']);
		static::assertFalse($rights['can_delete']);
	}

	public function testAForeignOrUnknownPlaylistAllowsNothingAndIsNoError(): void
	{
		$this->actingAs(2);

		static::assertSame(['success' => true, 'can_edit' => false, 'can_delete' => false, 'can_share' => false, 'can_version' => false, 'has_reports' => false], $this->rights(2));
		static::assertSame(['success' => true, 'can_edit' => false, 'can_delete' => false, 'can_share' => false, 'can_version' => false, 'has_reports' => false], $this->rights(99));
	}

	public function testAPlaylistIsDeletedWithItsItems(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement("INSERT INTO playlists_items (item_id, playlist_id, UID, item_order, item_type, file_resource, item_name) VALUES (8, 4, 2, 1, 'template', '7', 'x')");
		$this->connection->executeStatement("INSERT INTO user_vip (UID, vip_name, unit_id) VALUES (3, 'playlists_viewer', '4')");

		$response = $this->controller->delete($this->request('DELETE', body: ['playlist_id' => '4']), $this->newResponse());

		$this->assertSuccess($response);
		static::assertSame(0, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists WHERE playlist_id = 4'));
		static::assertSame(0, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists_items WHERE playlist_id = 4'));
		static::assertSame(3, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists'));
		static::assertSame(0, (int) $this->databaseValue('SELECT COUNT(*) FROM user_vip'), 'The shares go with the playlist.');
	}

	public function testAPlaylistInUseIsNotDeleted(): void
	{
		$this->actingAs(1);

		try
		{
			$this->controller->delete($this->request('DELETE', body: ['playlist_id' => '3']), $this->newResponse());
			static::fail('A playlist in use must stay.');
		}
		catch (TranslatableModuleException $e)
		{
			static::assertSame('playlist_in_use', $e->getTranslationKey());
			static::assertSame(1, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists WHERE playlist_id = 3'));
		}
	}

	public function testAnEditorOfASharedPlaylistMayEditButNotDeleteIt(): void
	{
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 3, 'playlists', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 3, 'playlists', 4, AclSections::EDITOR);
		$this->actingAs(3);

		static::assertTrue($this->rights(4)['can_edit']);
		static::assertFalse($this->rights(4)['can_delete']);

		$this->expectException(AccessDeniedException::class);
		try
		{
			$this->controller->delete($this->request('DELETE', body: ['playlist_id' => '4']), $this->newResponse());
		}
		finally
		{
			static::assertSame(1, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists WHERE playlist_id = 4'));
		}
	}

	public function testDeleteNeedsAPlaylist(): void
	{
		$this->actingAs(2);

		$this->assertError($this->controller->delete($this->request('DELETE', body: []), $this->newResponse()), 'Playlist ID not valid.');
		static::assertSame(4, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists'));
	}

	public function testAForeignPlaylistCanNotBeDeletedOrChanged(): void
	{
		$this->actingAs(2);

		foreach (['delete', 'storeSettings'] as $method)
		{
			try
			{
				$this->controller->$method($this->request('DELETE', body: ['playlist_id' => '2', 'shuffle' => 1, 'shuffle_picking' => 0, 'fill_default' => 'freeze', 'transition' => 'fade', 'transition_duration' => 1]), $this->newResponse());
				static::fail($method . ' did not throw AccessDeniedException');
			}
			catch (AccessDeniedException)
			{
				static::assertSame(4, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists'));
				static::assertSame(0, (int) $this->databaseValue('SELECT shuffle FROM playlists WHERE playlist_id = 2'));
			}
		}
	}

	public function testAnUnknownPlaylistIsNotFound(): void
	{
		$this->actingAs(2);

		$this->expectException(NotFoundException::class);
		$this->controller->delete($this->request('DELETE', body: ['playlist_id' => '999']), $this->newResponse());
	}

	/**
	 * @param array<string,mixed> $changes
	 */
	private function storeSettings(array $changes = []): ResponseInterface
	{
		return $this->controller->storeSettings($this->request('PATCH', body: $changes + ['playlist_id' => '1', 'shuffle' => 1, 'shuffle_picking' => 2, 'fill_default' => 'freeze', 'transition' => '', 'transition_duration' => 1]), $this->newResponse());
	}

	/**
	 * @return array<mixed>
	 */
	private function storedSettings(): array
	{
		$row = (array) $this->connection->fetchAssociative('SELECT CAST(shuffle AS INTEGER) AS shuffle, CAST(shuffle_picking AS INTEGER) AS shuffle_picking, properties FROM playlists WHERE playlist_id = 1');

		return ['properties' => $row['properties'] === '' ? [] : unserialize((string) $row['properties'])] + $row;
	}

	public function testTheSettingsAreStoredAndAreAChange(): void
	{
		$this->actingAs(2);
		$this->connection->update('playlists', ['release_status' => 'released'], ['playlist_id' => 1]);

		$response = $this->storeSettings();

		$this->assertSuccess($response);
		static::assertSame(27, $this->json($response)['playlist_metrics']['duration']);
		static::assertEquals(['shuffle' => 1, 'shuffle_picking' => 2, 'properties' => ['fill_default' => 'freeze']], $this->storedSettings());
		static::assertSame('in_progress', $this->databaseValue('SELECT release_status FROM playlists WHERE playlist_id = 1'));

		foreach (['remove', 'hold', 'transition', 'auto', ''] as $value)
		{
			$this->assertSuccess($this->storeSettings(['shuffle' => 0, 'shuffle_picking' => 0, 'fill_default' => $value]));
			static::assertEquals(['shuffle' => 0, 'shuffle_picking' => 0, 'properties' => $value === '' ? [] : ['fill_default' => $value]], $this->storedSettings());
		}

		$this->assertSuccess($this->storeSettings(['fill_default' => '', 'transition' => 'barWipe', 'transition_duration' => 1.5]));
		static::assertSame(['transition' => 'barWipe', 'transition_duration' => 1.5], $this->storedSettings()['properties']);
		$this->assertSuccess($this->storeSettings(['fill_default' => '', 'transition' => 'none', 'transition_duration' => 0]));
		static::assertSame(['transition' => 'none'], $this->storedSettings()['properties']);
		$this->assertSuccess($this->storeSettings(['fill_default' => '']));
		static::assertSame([], $this->storedSettings()['properties']);
	}

	public function testInvalidSettingsAreNotStored(): void
	{
		$this->actingAs(2);

		foreach (['stay', ['freeze'], null] as $value)
			$this->assertError($this->storeSettings(['fill_default' => $value]), 'Fill default not valid.');
		foreach (['dissolve', ['fade'], null] as $value)
			$this->assertError($this->storeSettings(['transition' => $value]), 'Transition not valid.');
		foreach ([0, 0.05, 10.1, 'abc', [1], null] as $value)
			$this->assertError($this->storeSettings(['transition' => 'fade', 'transition_duration' => $value]), 'Transition not valid.');
		foreach (['abc', '-5', -1, ['2'], null] as $value)
			$this->assertError($this->storeSettings(['shuffle_picking' => $value]), 'No picking value found.');
		$this->assertError($this->storeSettings(['playlist_id' => 'abc']), 'Playlist ID not valid.');
		static::assertEquals(['shuffle' => 0, 'shuffle_picking' => 0, 'properties' => []], $this->storedSettings());
	}

	public function testAPlaylistIdOfTheWrongTypeIsNoPlaylist(): void
	{
		$this->actingAs(2);

		foreach (['delete', 'storeSettings'] as $method)
		{
			foreach (['1abc', ['1'], '-1'] as $playlistId)
				$this->assertError($this->controller->$method($this->request('DELETE', body: ['playlist_id' => $playlistId]), $this->newResponse()), 'Playlist ID not valid.');
			static::assertSame(0, (int) $this->databaseValue('SELECT shuffle FROM playlists WHERE playlist_id = 1'));
		}
		$this->assertError($this->controller->loadZone($this->request('GET'), $this->newResponse(), ['playlist_id' => ['1']]), 'Playlist ID not valid.');
		$this->assertError($this->controller->findById($this->request('GET'), $this->newResponse(), ['playlist_id' => '1abc']), 'Playlist ID not valid.');
		static::assertSame(4, (int) $this->databaseValue('SELECT COUNT(*) FROM playlists'));
	}

	public function testWithoutABodyEverythingIsMissing(): void
	{
		$this->actingAs(2);
		$request = $this->request('PATCH')->withParsedBody(null);

		$this->assertError($this->controller->delete($request, $this->newResponse()), 'Playlist ID not valid.');
		$this->assertError($this->controller->storeSettings($request, $this->newResponse()), 'Playlist ID not valid.');
		$this->assertError($this->controller->saveZone($request, $this->newResponse(), ['playlist_id' => '1']), 'Invalid zone data.');
	}

	/**
	 * @return array<string,mixed> a zone as the editor sends it
	 */
	private function zone(int $playlistId, string $name = 'Haupt'): array
	{
		return ['zone_name' => $name, 'zone_left' => 0, 'zone_top' => 0, 'zone_width' => 1280, 'zone_height' => 720, 'zone_z-index' => 0, 'zone_bgcolor' => '#ff0000', 'zone_playlist_id' => $playlistId];
	}

	public function testTheZonesAreSavedAndLoaded(): void
	{
		$this->actingAs(2);
		$layout = ['resolution' => '1920x1080', 'zoom' => 70, 'export_unit' => 'pixel', 'zones' => [$this->zone(3), $this->zone(0, 'Frei')]];

		$saved = $this->controller->saveZone($this->request(body: $layout), $this->newResponse(), ['playlist_id' => '1']);
		$loaded = $this->controller->loadZone($this->request('GET'), $this->newResponse(), ['playlist_id' => '1']);

		$this->assertSuccess($saved);
		static::assertSame($layout, $this->json($loaded)['zones']);
	}

	public function testOnlyTheLayoutIsSaved(): void
	{
		$this->actingAs(2);

		$this->controller->saveZone($this->request(body: ['resolution' => '1280x720', 'unknown' => 'x', 'zones' => [['unknown' => 'y'] + $this->zone(0)]]), $this->newResponse(), ['playlist_id' => '1']);

		static::assertSame(
			['resolution' => '1280x720', 'zoom' => 70, 'export_unit' => 'pixel', 'zones' => [$this->zone(0)]],
			unserialize((string) $this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 1'))
		);
	}

	public function testAnInvalidLayoutIsRejectedAndNothingIsSaved(): void
	{
		$this->actingAs(2);
		$invalid = [
			'no resolution'            => ['zones' => []],
			'a resolution as text'     => ['resolution' => 'big'],
			'a resolution of zero'     => ['resolution' => '0x1080'],
			'an unknown unit'          => ['resolution' => '1920x1080', 'export_unit' => 'inch'],
			'zones as text'            => ['resolution' => '1920x1080', 'zones' => 'all'],
			'a zone without a color'   => ['resolution' => '1920x1080', 'zones' => [['zone_bgcolor' => null] + $this->zone(0)]],
			'a color with a quote'     => ['resolution' => '1920x1080', 'zones' => [['zone_bgcolor' => 'red" onload="x'] + $this->zone(0)]],
			'a negative size'          => ['resolution' => '1920x1080', 'zones' => [['zone_width' => -1] + $this->zone(0)]],
			'a playlist as array'      => ['resolution' => '1920x1080', 'zones' => [['zone_playlist_id' => [3]] + $this->zone(0)]],
		];

		foreach ($invalid as $label => $layout)
			$this->assertError($this->controller->saveZone($this->request(body: $layout), $this->newResponse(), ['playlist_id' => '1']), 'Invalid zone data.');
		static::assertNull($this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 1'));
	}

	public function testZonesCanNotBeSavedWithoutAPlaylist(): void
	{
		$this->actingAs(2);

		$this->assertError($this->controller->saveZone($this->request(body: ['resolution' => '1x1']), $this->newResponse(), []), 'Playlist ID not valid.');
		static::assertNull($this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 1'));
	}

	/**
	 * The playlists of the zones are played on the players of this playlist: only playlists the user may edit.
	 */
	public function testAZoneCanNotPlayAForeignPlaylist(): void
	{
		$this->actingAs(2);
		$layout = ['resolution' => '1920x1080', 'zones' => [$this->zone(3), $this->zone(2)]];

		try
		{
			$this->controller->saveZone($this->request(body: $layout), $this->newResponse(), ['playlist_id' => '1']);
			static::fail('Expected AccessDeniedException');
		}
		catch (AccessDeniedException)
		{
			static::assertNull($this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 1'));
		}
	}

	public function testTheAdminMayPlayEveryPlaylistInAZone(): void
	{
		$this->actingAs(1);

		$this->assertSuccess($this->controller->saveZone($this->request(body: ['resolution' => '1920x1080', 'zones' => [$this->zone(2)]]), $this->newResponse(), ['playlist_id' => '1']));
	}

	public function testAZoneCanNotPlayAnUnknownPlaylist(): void
	{
		$this->actingAs(2);

		$this->expectException(NotFoundException::class);
		$this->controller->saveZone($this->request(body: ['resolution' => '1920x1080', 'zones' => [$this->zone(999)]]), $this->newResponse(), ['playlist_id' => '1']);
	}

	public function testAZoneCanNotPlayThePlaylistItself(): void
	{
		$this->actingAs(2);

		$this->expectException(TranslatableModuleException::class);
		$this->controller->saveZone($this->request(body: ['resolution' => '1920x1080', 'zones' => [$this->zone(1)]]), $this->newResponse(), ['playlist_id' => '1']);
	}

	/**
	 * The playlist id of the route counts, not one in the body.
	 */
	public function testTheZonesAreSavedForThePlaylistOfTheRoute(): void
	{
		$this->actingAs(2);

		$this->controller->saveZone($this->request(body: ['playlist_id' => '2', 'resolution' => '1x1']), $this->newResponse(), ['playlist_id' => '1']);

		static::assertNotNull($this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 1'));
		static::assertNull($this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 2'));
	}

	public function testTheZonesOfAForeignPlaylistCanNotBeSavedOrLoaded(): void
	{
		$this->actingAs(2);

		try
		{
			$this->controller->saveZone($this->request(body: ['resolution' => '1x1']), $this->newResponse(), ['playlist_id' => '2']);
			static::fail('Expected AccessDeniedException');
		}
		catch (AccessDeniedException)
		{
			static::assertNull($this->databaseValue('SELECT layout FROM playlists WHERE playlist_id = 2'));
		}

		$this->expectException(AccessDeniedException::class);
		$this->controller->loadZone($this->request('GET'), $this->newResponse(), ['playlist_id' => '2']);
	}

	public function testTheNameOfAPlaylistIsGivenToWhoMayEditIt(): void
	{
		$this->actingAs(2);

		$response = $this->controller->findById($this->request('GET'), $this->newResponse(), ['playlist_id' => '1']);

		static::assertSame(['playlist_id' => 1, 'name' => 'Annas Lobby'], $this->json($response));
		$this->assertError($this->controller->findById($this->request('GET'), $this->newResponse(), []), 'Playlist ID not valid.');
		$this->expectException(AccessDeniedException::class);
		$this->controller->findById($this->request('GET'), $this->newResponse(), ['playlist_id' => '2']);
	}

	public function testAUserFindsOnlyHisOwnPlaylists(): void
	{
		$this->actingAs(2);

		static::assertSame(
			[['id' => 4, 'name' => 'Frei'], ['id' => 3, 'name' => 'Annas leere Liste'], ['id' => 1, 'name' => 'Annas Lobby']],
			$this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'master']))
		);
		static::assertSame([], $this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'internal'])));
	}

	public function testAPlaylistSharedForUsingIsFoundUntilTheShareIsRevoked(): void
	{
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'playlists', AclSections::VIEWER, true);
		$grants->setUnitRole(1, 2, 'playlists', 2, AclSections::VIEWER);
		$this->actingAs(2);

		static::assertSame([['id' => 2, 'name' => 'Bernds Kantine']], $this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'internal'])));

		$grants->setUnitRole(1, 2, 'playlists', 2, null);
		static::assertSame([], $this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'internal'])));
	}

	/**
	 * The search is no page of the list: every playlist is found.
	 */
	public function testTheSearchFindsAllPlaylistsNotOnlyAPage(): void
	{
		for ($id = 10; $id < 22; $id++)
			$this->connection->executeStatement("INSERT INTO playlists (playlist_id, UID, playlist_mode, playlist_name) VALUES (?, 2, 'master', ?)", [$id, 'Liste ' . $id]);
		$this->actingAs(2);

		static::assertCount(15, $this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'master'])));
	}

	public function testThePlaylistsAreFoundByAPartOfTheName(): void
	{
		$this->actingAs(2);

		static::assertSame(
			[['id' => 3, 'name' => 'Annas leere Liste'], ['id' => 1, 'name' => 'Annas Lobby']],
			$this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'master', 'playlist_name' => 'Anna']))
		);
	}

	public function testTheAdminFindsThePlaylistsOfEveryone(): void
	{
		$this->actingAs(1);

		static::assertSame([['id' => 2, 'name' => 'Bernds Kantine']], $this->json($this->controller->findByName($this->request('GET'), $this->newResponse(), ['playlist_mode' => 'internal'])));
	}

	public function testThePlaylistsForAPlayerAreMasterAndMultizonePlaylists(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement("INSERT INTO playlists (playlist_id, UID, playlist_mode, playlist_name) VALUES (5, 2, 'multizone', 'Zonen'), (6, 2, 'internal', 'Innen')");

		$found = $this->json($this->controller->findForPlayerAssignment($this->request('GET'), $this->newResponse(), []));

		static::assertSame([5, 4, 3, 1], array_column($found, 'id'));
	}
}
