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

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Security\Crypt;
use App\Modules\Playlists\Collector\Builder\BuildHelper;
use App\Modules\Playlists\Collector\ContentReader;
use App\Modules\Playlists\Collector\ExternalContentReader;
use App\Modules\Playlists\Helper\FillDefault;
use App\Modules\Playlists\Helper\TemplateItemName;
use Defuse\Crypto\Crypto;
use GuzzleHttp\Client;
use App\Modules\Playlists\Services\ExportService;
use App\Modules\Playlists\Services\PlaylistsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Tests\Integration\Modules\Playlists\BuildsExportService;
use Tests\Integration\Support\ContainerTestCase;
use Tests\Integration\Support\MediaWorkspace;
use Throwable;

/**
 * The export of a playlist to the SMIL files of the players. The files are written into a temporary
 * directory, everything else is the real application. Fixtures: playlist 1 of anna has the items 1 to 5
 * (68 seconds, 1170 bytes), playlist 2 of bernd is nested in it.
 */
#[Group('acl')]
class ExportServiceTest extends ContainerTestCase
{
	use BuildsExportService;

	private MediaWorkspace $workspace;
	private ExportService $exportService;

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->loadFixture('playlists/mediapool_files.sql');
		$this->loadFixture('playlists/items.sql');
		$this->workspace    = new MediaWorkspace();
		$this->exportService = $this->buildExportService($this->workspace);
	}

	protected function tearDown(): void
	{
		$this->workspace->remove();
		parent::tearDown();
	}

	public function testTheSmilFilesAreWrittenAndTheMetricsAreStored(): void
	{
		$this->actingAs(2);

		$this->exportService->exportToSmil(1);

		foreach (['prefetch', 'items', 'exclusive'] as $file)
			static::assertFileExists($this->workspace->absolute('/var/smil/playlists/1/' . $file . '.smil'));
		static::assertSame([68, 1170, 63], array_map(intval(...), (array) $this->connection->fetchNumeric('SELECT duration, filesize, owner_duration FROM playlists WHERE playlist_id = 1')));
		static::assertNotSame('0000-00-00 00:00:00', $this->connection->fetchOne('SELECT export_time FROM playlists WHERE playlist_id = 1'));
		static::assertFalse($this->connection->isTransactionActive());
	}

	/**
	 * @return array<string,array{string,array<string,string>,string}>
	 */
	public static function streams(): array
	{
		return [
			'without credentials' => ['rtsp://cam.example.com:554/live/1', [], 'rtsp://cam.example.com:554/live/1'],
			'with credentials'    => ['rtsp://cam.example.com:554/live/1', ['stream_username' => 'admin', 'stream_password' => 'secret'], 'rtsp://admin:secret@cam.example.com:554/live/1'],
			'encrypted'           => ['rtsps://cam.example.com', ['stream_username' => 'admin', 'stream_password' => 'secret'], 'rtsps://admin:secret@cam.example.com'],
			'special characters'  => ['rtsp://cam.example.com/1', ['stream_username' => 'me@home', 'stream_password' => 'a:b/c d&+'], 'rtsp://me%40home:a%3Ab%2Fc%20d%26%2B@cam.example.com/1'],
		];
	}

	/**
	 * The player connects to the stream itself, so it needs the credentials. There is no file to load before.
	 *
	 * @param array<string,string> $credentials
	 */
	#[DataProvider('streams')]
	public function testAStreamIsPlayedFromItsUrlAndNotPrefetched(string $url, array $credentials, string $expected): void
	{
		$this->actingAs(2);
		$key      = $this->container->get(Crypt::class)->getEncryptionKey();
		$metadata = ['size' => 0, 'dimensions' => [], 'duration' => 0, 'stream_url' => $url]
			+ array_map(static fn(string $credential): string => Crypto::encrypt($credential, $key), $credentials);
		$this->connection->executeStatement("UPDATE mediapool_files SET mimetype = 'video/x-stream', extension = 'stream', metadata = ? WHERE checksum = 'checksum-video'", [json_encode($metadata)]);
		$this->connection->executeStatement("UPDATE playlists_items SET mimetype = 'video/x-stream', datasource = 'stream' WHERE item_id = 2");

		$this->exportService->exportToSmil(1);

		$read = fn(string $file): string => (string) file_get_contents($this->workspace->absolute('/var/smil/playlists/1/' . $file . '.smil'));
		static::assertStringContainsString('src="' . $expected . '"', $read('items'));
		static::assertStringNotContainsString('cam.example.com', $read('prefetch'));
		static::assertStringNotContainsString('checksum-video', $read('prefetch'));
		static::assertStringNotContainsString('delivery.php/checksum-video', $read('items'));
	}

	/**
	 * Only the mode multizone takes the zones, a layout of another playlist is left over from a former mode.
	 */
	public function testAPlaylistWhichIsNoMultizoneIsExportedWithItsLayout(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement('UPDATE playlists SET layout = ? WHERE playlist_id = 1', [serialize(['zones' => ['screen1' => ['zone_playlist_id' => 3]]])]);

		$this->exportService->exportToSmil(1);

		static::assertFileExists($this->workspace->absolute('/var/smil/playlists/1/items.smil'));
		static::assertSame(68, (int) $this->connection->fetchOne('SELECT duration FROM playlists WHERE playlist_id = 1'));
	}

	public function testTheExportOfANestedPlaylistUpdatesTheItemsWhichStandForIt(): void
	{
		$this->actingAs(3);

		$this->exportService->exportToSmil(2);

		// item 3 of the playlist 1 stands for 2: the 3 and 8 seconds of the items 6 and 7
		static::assertSame(11, (int) $this->connection->fetchOne('SELECT item_duration FROM playlists_items WHERE item_id = 3'));
		static::assertSame(74, (int) $this->connection->fetchOne('SELECT duration FROM playlists WHERE playlist_id = 1'));
	}

	public function testTheExportedFilesOfNestedPlaylistsAreCollectedToOne(): void
	{
		$this->actingAs(1);
		foreach ([3, 2, 1] as $playlistId)
			$this->exportService->exportToSmil($playlistId);
		$reader = new ContentReader($this->workspace->config, $this->workspace->filesystem);

		$items = (new BuildHelper($reader, new ExternalContentReader($this->workspace->filesystem, new Client(), 'var/smil/playlists'), new NullLogger()))->collectItems(1);
		static::assertStringNotContainsString('{ITEMS_', $items);
		// the items of the playlist 1 in their order, the playlist 2 and the empty playlist 3 nested at the place of the item 3
		$titles = ['title="bild.jpg"', 'title="film.mp4"', '<seq title="Bernds Kantine"', '<seq title="Annas leere Liste"', 'delivery.php/tpl/7-', 'title="doc.pdf"', 'delivery.php/tpl/5-'];
		$last   = -1;
		foreach ($titles as $title)
		{
			$position = strpos($items, $title);
			static::assertNotFalse($position, $title . ' is missing');
			static::assertGreaterThan($last, $position, $title . ' is in the wrong place');
			$last = $position;
		}
	}

	/**
	 * Playlist 3 is nested in 2, 2 in 1. The value is the one of the last export of the nested playlist, the outer
	 * playlist is not exported again.
	 */
	public function testANestedPlaylistHasItsOwnFillDefaultOnlyWhenItIsSet(): void
	{
		$this->actingAs(1);
		foreach ([3, 2, 1] as $playlistId)
			$this->exportService->exportToSmil($playlistId);
		$helper = new BuildHelper(new ContentReader($this->workspace->config, $this->workspace->filesystem), new ExternalContentReader($this->workspace->filesystem, new Client(), 'var/smil/playlists'), new NullLogger());
		static::assertStringNotContainsString('fillDefault', $helper->collectItems(1));

		$this->connection->executeStatement("UPDATE playlists SET properties = ? WHERE playlist_id = 2", [serialize(['fill_default' => 'freeze'])]);
		static::assertStringNotContainsString('fillDefault', $helper->collectItems(1), 'not exported yet');

		$this->exportService->exportToSmil(2);
		$items = $helper->collectItems(1);
		static::assertSame(1, substr_count($items, 'fillDefault'));
		static::assertMatchesRegularExpression('/<seq title="Bernds Kantine"[^>]* fillDefault="freeze">/', $items);
		static::assertSame(FillDefault::FREEZE, $helper->findFillDefault(2));
		static::assertSame(FillDefault::INHERIT, $helper->findFillDefault(1));

		$this->workspace->filesystem->write('var/smil/playlists/1/exclusive.smil', '<priorityClass><seq begin="0" >{ITEMS_2}</seq></priorityClass>');
		static::assertStringContainsString('<seq begin="0" fillDefault="freeze">', $helper->collectExclusives(1));
	}

	private function exportedFile(string $file, int $playlistId = 1): string
	{
		return $this->workspace->filesystem->read('var/smil/playlists/' . $playlistId . '/' . $file);
	}

	/**
	 * The items 1, 2, 4 and 5 are media, 3 is a nested playlist: its media have the transition of their playlist.
	 */
	public function testTheMediaNameTheTransitionOfTheSettingsThePlaylistOrTheirOwn(): void
	{
		$this->actingAs(2);
		$this->exportService->exportToSmil(1);
		static::assertSame(4, substr_count($this->exportedFile('items.smil'), ' transIn="default" '));
		static::assertSame('', $this->exportedFile('fill_default.txt'), 'the index decides');

		$this->connection->update('playlists', ['properties' => serialize(['transition' => 'fade', 'transition_duration' => 1.5])], ['playlist_id' => 1]);
		$this->connection->update('playlists_items', ['properties' => serialize(['transition' => 'barWipe', 'transition_duration' => 2.0])], ['item_id' => 1]);
		$this->connection->update('playlists_items', ['properties' => serialize(['transition' => 'none'])], ['item_id' => 2]);
		$this->exportService->exportToSmil(1);
		preg_match_all('/transIn="([^"]*)"/', $this->exportedFile('items.smil'), $matches);
		static::assertSame(['barWipe-2000', 'fade-1500', 'fade-1500'], $matches[1]);
		static::assertSame('transition', $this->exportedFile('fill_default.txt'), 'the picture before stays for the transition');
	}

	public function testAChosenFillDefaultStaysWithATransition(): void
	{
		$this->actingAs(2);
		$this->connection->update('playlists', ['properties' => serialize(['fill_default' => 'remove', 'transition' => 'fade', 'transition_duration' => 1.0])], ['playlist_id' => 1]);

		$this->exportService->exportToSmil(1);

		static::assertSame('remove', $this->exportedFile('fill_default.txt'));
	}

	/**
	 * Item 5 is a template item. After an update its image is still named by the item id: the export gives it
	 * the name of the content and links to it. The image of a former content stays for a restored version.
	 */
	public function testTheExportLinksToTheImageOfTheExportedContentAndKeepsTheFormerOnes(): void
	{
		$this->actingAs(2);
		$directory = $this->workspace->absolute('/var/storage/playlists/items/originals');
		mkdir($directory, 0775, true);
		mkdir($this->workspace->absolute('/var/storage/playlists/items/thumbs'), 0775, true);
		file_put_contents($directory . '/5.png', 'image');
		file_put_contents($directory . '/5-0123456789abcdef0123456789abcdef.png', 'former content');
		$name = $this->container->get(TemplateItemName::class)->build(5, (string) $this->connection->fetchOne('SELECT content_data FROM playlists_items WHERE item_id = 5'));

		$this->exportService->exportToSmil(1);

		$files = array_values(array_diff((array) scandir($directory), ['.', '..']));
		static::assertEqualsCanonicalizing(['5-0123456789abcdef0123456789abcdef.png', $name . '.png'], $files);
		static::assertSame('image', file_get_contents($directory . '/' . $name . '.png'));
		static::assertStringContainsString('delivery.php/tpl/' . $name . '.png', (string) file_get_contents($this->workspace->absolute('/var/smil/playlists/1/items.smil')));
	}

	/**
	 * An image with the name of the content exists already: the image named by the item id does not replace it.
	 */
	public function testAnImageOfTheContentIsNotReplacedByTheFormerImage(): void
	{
		$this->actingAs(2);
		$directory = $this->workspace->absolute('/var/storage/playlists/items/originals');
		mkdir($directory, 0775, true);
		$name = $this->container->get(TemplateItemName::class)->build(5, (string) $this->connection->fetchOne('SELECT content_data FROM playlists_items WHERE item_id = 5'));
		file_put_contents($directory . '/5.png', 'former');
		file_put_contents($directory . '/' . $name . '.jpg', 'current');

		$this->exportService->exportToSmil(1);

		static::assertSame('former', file_get_contents($directory . '/5.png'));
		static::assertSame('current', file_get_contents($directory . '/' . $name . '.jpg'));
		static::assertFileDoesNotExist($directory . '/' . $name . '.png');
	}

	public function testAUserMayNotExportAForeignPlaylist(): void
	{
		$this->actingAs(2);

		try
		{
			$this->exportService->exportToSmil(2);
			static::fail('Expected AccessDeniedException');
		}
		catch (AccessDeniedException)
		{
			static::assertFileDoesNotExist($this->workspace->absolute('/var/smil/playlists/2/items.smil'));
			static::assertSame(0, (int) $this->connection->fetchOne('SELECT duration FROM playlists WHERE playlist_id = 2'));
		}
	}

	/**
	 * The files are written after the metrics are stored. When the writing fails nothing is stored.
	 */
	public function testNothingIsStoredWhenTheFilesCanNotBeWritten(): void
	{
		$this->actingAs(3);
		// a file where the directory of the smil files should be
		mkdir($this->workspace->absolute('/var/smil'), 0775, true);
		file_put_contents($this->workspace->absolute('/var/smil/playlists'), 'blocked');

		try
		{
			$this->exportService->exportToSmil(2);
			static::fail('Expected an exception of the file system');
		}
		catch (Throwable)
		{
			static::assertSame(5, (int) $this->connection->fetchOne('SELECT item_duration FROM playlists_items WHERE item_id = 3'));
			static::assertSame(0, (int) $this->connection->fetchOne('SELECT duration FROM playlists WHERE playlist_id = 1'));
			static::assertSame('0000-00-00 00:00:00', $this->connection->fetchOne('SELECT export_time FROM playlists WHERE playlist_id = 2'));
		}
	}

	private function makeMultizone(int $playlistId, int $zonePlaylistId): void
	{
		$this->connection->executeStatement("UPDATE playlists SET playlist_mode = 'multizone', layout = ? WHERE playlist_id = ?", [serialize(['resolution' => '1920x1080', 'zones' => ['screen1' => ['zone_playlist_id' => $zonePlaylistId], 'screen2' => ['zone_playlist_id' => 0]]]), $playlistId]);
	}

	/**
	 * The players get the zone playlists as they were exported: the export of the multizone playlist does not write
	 * their files again, it takes their stored metrics.
	 */
	public function testAMultizonePlaylistTakesItsZonesAsTheyWereExported(): void
	{
		$this->actingAs(2);
		$this->exportService->exportToSmil(1);
		$file = $this->workspace->absolute('/var/smil/playlists/1/items.smil');
		file_put_contents($file, 'as exported before');
		$this->makeMultizone(3, 1);

		$this->exportService->exportToSmil(3);

		static::assertSame('as exported before', file_get_contents($file));
		static::assertSame([68, 1170, 63], array_map(intval(...), (array) $this->connection->fetchNumeric('SELECT duration, filesize, owner_duration FROM playlists WHERE playlist_id = 3')));
		static::assertSame('released', $this->connection->fetchOne('SELECT release_status FROM playlists WHERE playlist_id = 3'));
	}

	/**
	 * A viewer may use a shared playlist as zone, but its export and release stay with its editors.
	 */
	public function testTheZonePlaylistOfAViewerIsNeitherExportedNorReleased(): void
	{
		$this->connection->executeStatement("INSERT INTO user_acl (UID, acl, module) VALUES (2, 1, 'playlists')");
		$this->connection->executeStatement("INSERT INTO user_vip (UID, vip_name, unit_id) VALUES (2, 'playlists_viewer', '2')");
		$this->actingAs(3);
		$this->exportService->exportToSmil(2);
		$this->connection->executeStatement("UPDATE playlists SET release_status = 'ready' WHERE playlist_id = 2");
		$exportTime = $this->connection->fetchOne('SELECT export_time FROM playlists WHERE playlist_id = 2');
		$file = $this->workspace->absolute('/var/smil/playlists/2/items.smil');
		file_put_contents($file, 'released state of bernd');
		$this->actingAs(2);
		$this->makeMultizone(3, 2);

		$this->exportService->exportToSmil(3);

		static::assertSame('released state of bernd', file_get_contents($file));
		static::assertSame(['ready', $exportTime], array_values((array) $this->connection->fetchNumeric('SELECT release_status, export_time FROM playlists WHERE playlist_id = 2')));
	}

	public function testAZonePlaylistWhichWasNeverExportedStopsTheExport(): void
	{
		$this->actingAs(2);
		$this->makeMultizone(3, 1);

		try
		{
			$this->exportService->exportToSmil(3);
			static::fail('Expected TranslatableModuleException');
		}
		catch (TranslatableModuleException $e)
		{
			static::assertSame('zone_playlist_not_exported', $e->getTranslationKey());
			static::assertSame(['playlist_name' => 'Annas Lobby'], $e->getReplacements());
			static::assertFileDoesNotExist($this->workspace->absolute('/var/smil/playlists/1/items.smil'));
			static::assertSame('0000-00-00 00:00:00', $this->connection->fetchOne('SELECT export_time FROM playlists WHERE playlist_id = 3'));
		}
	}

	/**
	 * A zone without a playlist (0 or none at all) is skipped, the zones after it count.
	 */
	public function testEmptyZonesAreSkipped(): void
	{
		$this->actingAs(2);
		$this->exportService->exportToSmil(1);
		$zones = ['screen1' => ['zone_playlist_id' => 0], 'screen2' => [], 'screen3' => ['zone_playlist_id' => 1]];
		$this->connection->executeStatement("UPDATE playlists SET playlist_mode = 'multizone', layout = ? WHERE playlist_id = 3", [serialize(['resolution' => '1920x1080', 'zones' => $zones])]);

		$this->exportService->exportToSmil(3);

		static::assertSame([68, 1170, 63], array_map(intval(...), (array) $this->connection->fetchNumeric('SELECT duration, filesize, owner_duration FROM playlists WHERE playlist_id = 3')));
		static::assertFalse($this->connection->isTransactionActive());
	}

	public function testAMultizonePlaylistWithoutZonePlaylistsHasNoDuration(): void
	{
		$this->actingAs(2);
		$this->connection->executeStatement("UPDATE playlists SET playlist_mode = 'multizone', duration = 5, filesize = 5, owner_duration = 5, layout = ? WHERE playlist_id = 3", [serialize(['resolution' => '1920x1080', 'zones' => ['screen1' => ['zone_playlist_id' => 0]]])]);

		$this->exportService->exportToSmil(3);

		static::assertSame([0, 0, 0], array_map(intval(...), (array) $this->connection->fetchNumeric('SELECT duration, filesize, owner_duration FROM playlists WHERE playlist_id = 3')));
		static::assertSame('released', $this->connection->fetchOne('SELECT release_status FROM playlists WHERE playlist_id = 3'));
	}

	/**
	 * A layout which is only saved does not reach the players: the file changes with the export.
	 */
	public function testTheExportWritesTheLayoutOfTheMultizonePlaylist(): void
	{
		$this->actingAs(2);
		$file   = $this->workspace->absolute('/var/smil/playlists/3/layout.json');
		$layout = ['resolution' => '1920x1080', 'export_unit' => 'percent', 'zones' => [['zone_left' => 66.666666666667, 'zone_playlist_id' => 0]]];
		$this->connection->executeStatement("UPDATE playlists SET playlist_mode = 'multizone', layout = ? WHERE playlist_id = 3", [serialize($layout)]);
		$this->exportService->exportToSmil(3);
		static::assertSame($layout, json_decode((string) file_get_contents($file), true));

		// all zones removed: this is a layout, too
		$empty = ['resolution' => '1280x720', 'export_unit' => 'pixel', 'zones' => []];
		$this->container->get(PlaylistsService::class)->saveZones(3, $empty);
		static::assertSame($layout, json_decode((string) file_get_contents($file), true));

		$this->exportService->exportToSmil(3);
		static::assertSame($empty, json_decode((string) file_get_contents($file), true));
	}
}
