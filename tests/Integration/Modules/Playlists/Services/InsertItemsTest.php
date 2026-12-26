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

namespace Tests\Integration\Modules\Playlists\Services;

use App\Framework\Database\BaseRepositories\Transactions;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\NotFoundException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Media\MediaUrlSigner;
use App\Modules\Auth\UserSession;
use App\Modules\Mediapool\Controller\MediaController;
use App\Modules\Mediapool\Services\MediaService;
use App\Modules\Playlists\Helper\TemplateItemName;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Services\InsertItems\AbstractInsertItem;
use App\Modules\Playlists\Services\InsertItems\InsertItemFactory;
use App\Modules\Playlists\Services\InsertItems\Media;
use App\Modules\Playlists\Services\InsertItems\Playlist;
use App\Modules\Playlists\Services\InsertItems\Template;
use App\Modules\Playlists\Services\PlaylistMetricsCalculator;
use App\Modules\Playlists\Services\PlaylistsService;
use App\Modules\Playlists\Services\WidgetsService;
use App\Modules\Templates\Services\TemplatesService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Tests\Integration\Support\ContainerTestCase;
use Tests\Integration\Support\MediaWorkspace;

/**
 * Inserting media, playlists and templates into a playlist. The new item takes its position, the items from there
 * move one down, and nothing of it stays when the insert fails. Fixtures: playlist 1 of anna has the items 1 to 5
 * (5 items, 68 seconds, 1170 bytes), playlist 2 of bernd is nested in it, playlist 3 of anna is empty and nested in 2.
 */
#[Group('acl')]
class InsertItemsTest extends ContainerTestCase
{
	private MediaWorkspace $workspace;
	private InsertItemFactory $factory;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('mediapool/nodes.sql');
		$this->loadFixture('templates/templates.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->loadFixture('playlists/mediapool_files.sql');
		$this->loadFixture('playlists/items.sql');
		$this->connection->executeStatement("UPDATE mediapool_files SET metadata = '{\"size\":5000,\"duration\":40}' WHERE checksum = 'checksum-video'");
		$this->connection->executeStatement("UPDATE mediapool_files SET metadata = '{\"size\":300}' WHERE checksum <> 'checksum-video'");

		$this->workspace = new MediaWorkspace();
		$this->factory   = new InsertItemFactory(
			$this->container->get(MediaService::class),
			$this->container->get(ItemsRepository::class),
			$this->container->get(Transactions::class),
			$this->container->get(PlaylistsService::class),
			$this->container->get(TemplatesService::class),
			$this->workspace->config,
			$this->workspace->filesystem,
			$this->container->get(MediaUrlSigner::class),
			$this->container->get(TemplateItemName::class),
			$this->container->get(PlaylistMetricsCalculator::class),
			$this->container->get(WidgetsService::class),
			$this->container->get(UserSession::class),
			new NullLogger()
		);
	}

	protected function tearDown(): void
	{
		$this->workspace->remove();
		parent::tearDown();
	}

	public function testTheFactoryCreatesTheInserterOfTheSource(): void
	{
		static::assertInstanceOf(Media::class, $this->factory->create('mediapool'));
		static::assertInstanceOf(Playlist::class, $this->factory->create('playlist'));
		static::assertInstanceOf(Template::class, $this->factory->create('template'));
		static::assertNull($this->factory->create('unknown'));
	}

	public function testAMediaTakesItsPositionAndMovesTheFollowingItems(): void
	{
		$this->actingAs(2);
		$this->released(1);

		$result = $this->inserter('mediapool')->insert(1, 'media-id-0000003', 2);

		$item = $this->item((int) $result['item']['item_id']);
		static::assertSame([1, 2, 40, 5000, 'checksum-video', 'film.mp4', 'mediapool'], [(int) $item['playlist_id'], (int) $item['item_order'], (int) $item['item_duration'], (int) $item['item_filesize'], $item['file_resource'], $item['item_name'], $item['item_type']]);
		static::assertSame(2, (int) $item['UID']);
		static::assertSame([1, 2, 3, 4, 5, 6], $this->orderOfPlaylist(1));
		// the item 1 stays, the item 2 moves from the position 2 to 3
		static::assertSame(1, (int) $this->connection->fetchOne('SELECT item_order FROM playlists_items WHERE item_id = 1'));
		static::assertSame(3, (int) $this->connection->fetchOne('SELECT item_order FROM playlists_items WHERE item_id = 2'));
		static::assertSame(
			['count_items' => 6, 'count_owner_items' => 5, 'filesize' => 6170, 'duration' => 108, 'owner_duration' => 103],
			$result['playlist_metrics']
		);
		static::assertArrayHasKey('thumbnail', $result['item']['urls']);
		$this->assertCommittedAndEdited(1);
	}

	/**
	 * A stream never ends, so it gets the default duration like an image. The export finds it by its datasource.
	 */
	public function testAStreamGetsTheDefaultDurationAndItsOwnDatasource(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement("UPDATE mediapool_files SET mimetype = 'video/x-stream', metadata = '{\"size\":0,\"duration\":0}' WHERE checksum = 'checksum-video'");

		$result = $this->inserter('mediapool')->insert(1, 'media-id-0000003', 2);

		$item = $this->item((int) $result['item']['item_id']);
		static::assertSame(['stream', 15, 0], [$item['datasource'], (int) $item['item_duration'], (int) $item['item_filesize']]);
	}

	#[DataProvider('mimeTypes')]
	public function testOnlyPlayableMediaAreInsertedAndOffered(string $mimeType, bool $playable): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement('UPDATE mediapool_files SET mimetype = ? WHERE media_id = ?', [$mimeType, 'media-id-0000004']);

		$request = new ServerRequestFactory()->createServerRequest('GET', '/')->withQueryParams(['filter' => 'playable']);
		$list    = json_decode((string) $this->container->get(MediaController::class)->list($request, new Response(), ['node_id' => '1'])->getBody(), true);
		static::assertSame($playable, in_array('media-id-0000004', array_column($list['media_list'], 'media_id'), true));

		try
		{
			$this->inserter('mediapool')->insert(1, 'media-id-0000004', 2);
			static::assertTrue($playable);
			static::assertSame([1, 2, 3, 4, 5, 6], $this->orderOfPlaylist(1));
		}
		catch (TranslatableModuleException $e)
		{
			static::assertFalse($playable);
			static::assertSame('media_not_playable', $e->getTranslationKey());
			static::assertSame([1, 2, 3, 4, 5], $this->orderOfPlaylist(1));
		}
	}

	/**
	 * @return array<string,array{string,bool}>
	 */
	public static function mimeTypes(): array
	{
		return [
			'an image'     => ['image/png', true],
			'a video'      => ['video/mp4', true],
			'a stream'     => ['video/x-stream', true],
			'a sound'      => ['audio/mpeg', true],
			'a widget'     => ['application/widget', true],
			'a pdf'        => ['application/pdf', false],
			'an archive'   => ['application/zip', false],
			'a firmware'   => ['application/vnd.android.package-archive', false],
			'a text'       => ['text/csv', false],
		];
	}

	public function testAVideoIsAFile(): void
	{
		$this->actingAs(2);

		$result = $this->inserter('mediapool')->insert(1, 'media-id-0000003', 2);

		static::assertSame('file', $this->item((int) $result['item']['item_id'])['datasource']);
	}

	/**
	 * Only a widget gets the values of its config, another media with a config does not.
	 */
	public function testAMediaWhichIsNoWidgetHasNoValues(): void
	{
		$this->actingAs(2);
		$config = '<?xml version="1.0" encoding="UTF-8"?><widget xmlns="http://www.w3.org/ns/widgets" xmlns:ia="http://schemas.iawidget.org/widgetconfig-1.0"><preference name="urls" ia:types="text" ia:mandatory="true" /></widget>';
		$this->connection->executeStatement("UPDATE mediapool_files SET config_data = ? WHERE media_id = 'media-id-0000003'", [$config]);

		$result = $this->inserter('mediapool')->insert(1, 'media-id-0000003', 1);

		static::assertSame('', $this->connection->fetchOne('SELECT content_data FROM playlists_items WHERE item_id = ?', [$result['item']['item_id']]));
	}

	public function testAMediaIsCutByTheTimeLimitOfThePlaylist(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement('UPDATE playlists SET time_limit = 100 WHERE playlist_id = 1');

		$result = $this->inserter('mediapool')->insert(1, 'media-id-0000003', 1);

		// anna owns 63 seconds already, 37 are left
		static::assertSame(37, (int) $this->connection->fetchOne('SELECT item_duration FROM playlists_items WHERE item_id = ?', [$result['item']['item_id']]));
		static::assertSame(100, $result['playlist_metrics']['owner_duration']);
	}

	public function testAWidgetStartsWithoutValues(): void
	{
		$this->actingAs(2);
		$config = '<?xml version="1.0" encoding="UTF-8"?><widget xmlns="http://www.w3.org/ns/widgets" xmlns:ia="http://schemas.iawidget.org/widgetconfig-1.0"><preference name="urls" ia:types="text" ia:mandatory="true" /></widget>';
		$this->connection->executeStatement("UPDATE mediapool_files SET mimetype = 'application/widget', config_data = ? WHERE media_id = 'media-id-0000004'", [$config]);

		$result = $this->inserter('mediapool')->insert(1, 'media-id-0000004', 1);

		static::assertSame(serialize([]), $this->connection->fetchOne('SELECT content_data FROM playlists_items WHERE item_id = ?', [$result['item']['item_id']]));
	}

	public function testAUserMayNotInsertIntoAForeignPlaylist(): void
	{
		$this->actingAs(3);

		$this->expectInsertToFail(AccessDeniedException::class, fn() => $this->inserter('mediapool')->insert(1, 'media-id-0000003', 1));
	}

	public function testAUserMayNotInsertAForeignPrivateMedia(): void
	{
		$this->actingAs(3);
		$this->connection->executeStatement("INSERT INTO mediapool_files (media_id, node_id, UID, checksum, mimetype, filename, extension, metadata) VALUES ('media-id-0000009', 8, 2, 'checksum-private', 'image/jpeg', 'privat.jpg', 'jpg', '{\"size\":1}')");

		$this->expectInsertToFail(AccessDeniedException::class, fn() => $this->inserter('mediapool')->insert(2, 'media-id-0000009', 1));
	}

	public function testAnUnknownMediaIsNotFound(): void
	{
		$this->actingAs(2);

		$this->expectInsertToFail(NotFoundException::class, fn() => $this->inserter('mediapool')->insert(1, 'media-id-9999999', 1));
	}

	/**
	 * The metrics are calculated after the insert. When they fail, the insert and the moved positions are gone.
	 */
	public function testNothingStaysWhenTheTimeLimitIsExceeded(): void
	{
		$this->actingAs(2);
		// anna owns 63 seconds in the playlist
		$this->connection->executeStatement('UPDATE playlists SET time_limit = 50 WHERE playlist_id = 1');

		$this->expectInsertToFail(TranslatableModuleException::class, fn() => $this->inserter('mediapool')->insert(1, 'media-id-0000003', 1));
	}

	public function testAPlaylistIsInsertedWithItsNameAndDuration(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement('UPDATE playlists SET duration = 12, filesize = 34 WHERE playlist_id = 3');
		$this->released(1);

		$result = $this->inserter('playlist')->insert(1, 3, 1);

		$item = $this->item((int) $result['item']['item_id']);
		static::assertSame(['playlist', '3', 'Annas leere Liste', 12, 34, 1], [$item['item_type'], $item['file_resource'], $item['item_name'], (int) $item['item_duration'], (int) $item['item_filesize'], (int) $item['item_order']]);
		static::assertSame([1, 2, 3, 4, 5, 6], $this->orderOfPlaylist(1));
		static::assertSame('/images/icons/playlist.svg', $result['item']['urls']['thumbnail']);
		static::assertSame(
			['count_items' => 6, 'count_owner_items' => 5, 'filesize' => 1204, 'duration' => 80, 'owner_duration' => 75],
			$result['playlist_metrics']
		);
		$this->assertCommittedAndEdited(1);
	}

	public function testAPlaylistCanNotBeInsertedIntoItself(): void
	{
		$this->actingAs(2);

		$this->expectInsertToFail(TranslatableModuleException::class, fn() => $this->inserter('playlist')->insert(1, 1, 1));
	}

	/**
	 * Playlist 1 contains 2 and 2 contains 3: inserting 1 into 3 would close the circle.
	 */
	public function testAPlaylistCanNotBeInsertedIntoAPlaylistWhichIsNestedInIt(): void
	{
		$this->actingAs(1);

		$this->expectInsertToFail(TranslatableModuleException::class, fn() => $this->inserter('playlist')->insert(3, 1, 1));
	}

	public function testAUserMayNotInsertAForeignPlaylist(): void
	{
		$this->actingAs(2);

		$this->expectInsertToFail(AccessDeniedException::class, fn() => $this->inserter('playlist')->insert(3, 2, 1));
	}

	/**
	 * In the core edition only the module admin may use templates.
	 */
	public function testATemplateIsInsertedWithACopyOfItsImages(): void
	{
		$this->actingAs(1);
		$this->workspace->filesystem->write('var/storage/templates/thumbs/2.jpg', 'thumb');
		$this->workspace->filesystem->write('var/storage/templates/originals/2.jpg', 'original');
		$this->released(1);

		$result = $this->inserter('template')->insert(1, 2, 3);

		$id   = (int) $result['item']['item_id'];
		$item = $this->item($id);
		static::assertSame(['template', '2', 'Annas Vorlage', 15, 0, 3, '{"objects":[]}'], [$item['item_type'], $item['file_resource'], $item['item_name'], (int) $item['item_duration'], (int) $item['item_filesize'], (int) $item['item_order'], $item['content_data']]);
		// named by the content, the export links to it, see ExportService
		$name = $this->container->get(TemplateItemName::class)->build($id, $item['content_data']);
		static::assertSame('thumb', $this->workspace->filesystem->read('var/storage/playlists/items/thumbs/' . $name . '.jpg'));
		static::assertSame('original', $this->workspace->filesystem->read('var/storage/playlists/items/originals/' . $name . '.jpg'));
		static::assertStringStartsWith('/media.php/item-thumb/' . $name . '.jpg?', $result['item']['urls']['thumbnail']);
		static::assertSame([1, 2, 3, 4, 5, 6], $this->orderOfPlaylist(1));
		static::assertSame(1, (int) $item['UID']);
		static::assertSame(
			['count_items' => 6, 'count_owner_items' => 4, 'filesize' => 1170, 'duration' => 83, 'owner_duration' => 63],
			$result['playlist_metrics']
		);
		$this->assertCommittedAndEdited(1);
	}

	public function testAUserMayNotInsertATemplate(): void
	{
		$this->actingAs(2);

		$this->expectInsertToFail(AccessDeniedException::class, fn() => $this->inserter('template')->insert(1, 2, 1));
	}

	/**
	 * The insert is rejected with the exception and leaves items and positions as they were.
	 *
	 * @param class-string<\Throwable> $exception
	 * @param callable():mixed $insert
	 */
	private function expectInsertToFail(string $exception, callable $insert): void
	{
		try
		{
			$insert();
			static::fail('Expected ' . $exception);
		}
		catch (\Throwable $e)
		{
			static::assertInstanceOf($exception, $e, $e::class . ': ' . $e->getMessage());
			static::assertSame(7, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM playlists_items'));
			static::assertSame([1, 2, 3, 4, 5], $this->orderOfPlaylist(1));
			static::assertFalse($this->connection->isTransactionActive());
		}
	}

	private function released(int $playlistId): void
	{
		$this->connection->update('playlists', ['release_status' => 'released'], ['playlist_id' => $playlistId]);
	}

	/**
	 * An insert is a change of the playlist: its release starts again.
	 */
	private function assertCommittedAndEdited(int $playlistId): void
	{
		static::assertFalse($this->connection->isTransactionActive());
		static::assertSame('in_progress', $this->connection->fetchOne('SELECT release_status FROM playlists WHERE playlist_id = ?', [$playlistId]));
	}

	private function inserter(string $source): AbstractInsertItem
	{
		return $this->factory->create($source) ?? static::fail('No inserter for ' . $source);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function item(int $itemId): array
	{
		$row = $this->connection->fetchAssociative('SELECT * FROM playlists_items WHERE item_id = ?', [$itemId]);

		return $row !== false ? $row : static::fail('No row for ' . $itemId);
	}

	/**
	 * @return list<int>
	 */
	private function orderOfPlaylist(int $playlistId): array
	{
		return array_map('intval', $this->connection->fetchFirstColumn('SELECT item_order FROM playlists_items WHERE playlist_id = ? ORDER BY item_order', [$playlistId]));
	}
}
