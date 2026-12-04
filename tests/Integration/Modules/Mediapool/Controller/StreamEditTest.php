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

namespace Tests\Integration\Modules\Mediapool\Controller;

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Framework\Security\Crypt;
use App\Modules\Mediapool\Controller\MediaController;
use Defuse\Crypto\Crypto;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * The URL and the credentials of a stream are edited with /async/mediapool/media/edit, like the name of a medium.
 * The browser never gets the credentials, so an empty field means: keep the stored one. With a new URL both
 * have to be entered again: otherwise an editor could send the stored ones to a server of his own.
 */
#[Group('acl')]
class StreamEditTest extends ControllerTestCase
{
	private const string STREAM  = '11111111-1111-4111-8111-111111111111';
	private const string PICTURE = '22222222-2222-4222-8222-222222222222';
	private const string PRIVATE = '33333333-3333-4333-8333-333333333333';

	private const string OLD_URL = 'rtsp://cam.example.com/old';
	private const string NEW_URL = 'rtsp://cam.example.com/new';

	private MediaController $controller;

	protected function setUp(): void
	{
		parent::setUp();
		$this->controller = $this->container->get(MediaController::class);
		$this->storeStream(self::STREAM, ['stream_username' => 'stored-user', 'stream_password' => 'stored-pass']);
	}

	/**
	 * @param array<string,string> $credentials
	 */
	private function storeStream(string $mediaId, array $credentials): void
	{
		$metadata = ['size' => 0, 'dimensions' => [], 'duration' => 0, 'stream_url' => self::OLD_URL] + $credentials;
		$this->connection->executeStatement("UPDATE mediapool_files SET mimetype = 'video/x-stream', metadata = ? WHERE media_id = ?", [json_encode($metadata), $mediaId]);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function metadata(string $mediaId = self::STREAM): array
	{
		$metadata = json_decode((string) $this->databaseValue('SELECT metadata FROM mediapool_files WHERE media_id = ?', $mediaId), true);
		static::assertIsArray($metadata);

		return $metadata;
	}

	/**
	 * @param array<string,mixed> $fields
	 */
	private function edit(array $fields, string $mediaId = self::STREAM): \Psr\Http\Message\ResponseInterface
	{
		return $this->controller->edit($this->request('POST', $fields + ['media_id' => $mediaId, 'filename' => 'Cam 1', 'description' => '']), $this->newResponse());
	}

	private function decrypt(mixed $encrypted): string
	{
		static::assertIsString($encrypted);

		return Crypto::decrypt($encrypted, $this->container->get(Crypt::class)->getEncryptionKey());
	}

	public function testTheUrlIsChangedAndTheChecksumStays(): void
	{
		$this->actingAs(2);
		$checksum = $this->databaseValue('SELECT checksum FROM mediapool_files WHERE media_id = ?', self::STREAM);

		$this->assertSuccess($this->edit(['stream_url' => self::NEW_URL, 'stream_use_auth' => '1', 'stream_auth_username' => 'admin', 'stream_auth_password' => 'secret']));

		static::assertSame(self::NEW_URL, $this->metadata()['stream_url']);
		static::assertSame($checksum, $this->databaseValue('SELECT checksum FROM mediapool_files WHERE media_id = ?', self::STREAM));
		// the playlists read the size and the duration
		static::assertSame(0, $this->metadata()['size']);
		static::assertSame(0, $this->metadata()['duration']);
	}

	public function testNewCredentialsAreStoredEncrypted(): void
	{
		$this->actingAs(2);

		$response = $this->edit(['stream_url' => self::OLD_URL, 'stream_use_auth' => '1', 'stream_auth_username' => 'admin', 'stream_auth_password' => ' secret ']);

		$this->assertSuccess($response);
		static::assertSame('admin', $this->decrypt($this->metadata()['stream_username']));
		static::assertSame(' secret ', $this->decrypt($this->metadata()['stream_password']));
		static::assertStringNotContainsString('secret', (string) $response->getBody());
	}

	/**
	 * @param array<string,string> $credentials
	 */
	#[DataProvider('incompleteCredentials')]
	public function testANewUrlNeedsBothCredentialsAgain(array $credentials, string $message): void
	{
		$this->actingAs(2);
		$before = $this->metadata();

		try
		{
			$this->edit($credentials + ['stream_url' => self::NEW_URL, 'stream_use_auth' => '1']);
			static::fail('Expected a TranslatableModuleException');
		}
		catch (TranslatableModuleException $e)
		{
			static::assertSame($message, $e->getTranslationKey());
		}

		static::assertSame($before, $this->metadata());
		static::assertSame('urlaub.jpg', $this->databaseValue('SELECT filename FROM mediapool_files WHERE media_id = ?', self::STREAM));
	}

	public function testWithTheSameUrlEmptyFieldsKeepBothCredentials(): void
	{
		$this->actingAs(2);
		$before = $this->metadata();

		$this->assertSuccess($this->edit(['stream_url' => self::OLD_URL, 'stream_use_auth' => '1', 'stream_auth_username' => '', 'stream_auth_password' => '']));

		static::assertSame($before, $this->metadata());
	}

	public function testAnEmptyUsernameKeepsTheStoredOne(): void
	{
		$this->actingAs(2);

		$this->assertSuccess($this->edit(['stream_url' => self::OLD_URL, 'stream_use_auth' => '1', 'stream_auth_username' => '', 'stream_auth_password' => 'new']));

		static::assertSame('stored-user', $this->metadata()['stream_username']);
		static::assertSame('new', $this->decrypt($this->metadata()['stream_password']));
	}

	public function testWithoutAuthenticationTheCredentialsAreRemoved(): void
	{
		$this->actingAs(2);

		$this->assertSuccess($this->edit(['stream_url' => self::OLD_URL, 'stream_use_auth' => '']));

		static::assertArrayNotHasKey('stream_username', $this->metadata());
		static::assertArrayNotHasKey('stream_password', $this->metadata());
	}

	/**
	 * @return array<string,array{array<string,string>,string}>
	 */
	public static function incompleteCredentials(): array
	{
		return [
			'no username' => [['stream_auth_password' => 'secret'], 'upload_stream_auth_username_missing'],
			'no password' => [['stream_auth_username' => 'admin'], 'upload_stream_auth_password_missing'],
		];
	}

	/**
	 * There is nothing to keep when the stream had no credentials before.
	 *
	 * @param array<string,string> $credentials
	 */
	#[DataProvider('incompleteCredentials')]
	public function testAStreamWithoutCredentialsNeedsBoth(array $credentials, string $message): void
	{
		$this->actingAs(2);
		$this->storeStream(self::STREAM, []);

		try
		{
			$this->edit($credentials + ['stream_url' => self::OLD_URL, 'stream_use_auth' => '1']);
			static::fail('Expected a TranslatableModuleException');
		}
		catch (TranslatableModuleException $e)
		{
			static::assertSame($message, $e->getTranslationKey());
		}

		static::assertArrayNotHasKey('stream_password', $this->metadata());
		static::assertSame('urlaub.jpg', $this->databaseValue('SELECT filename FROM mediapool_files WHERE media_id = ?', self::STREAM));
	}

	/**
	 * @return array<string,array{string,string}>
	 */
	public static function wrongUrls(): array
	{
		return [
			'empty'                  => ['', 'Enter a stream URL.'],
			'no scheme'              => ['cam.example.com', 'The stream URL is not valid.'],
			'a web page'             => ['http://cam.example.com/new', 'The stream URL is not valid.'],
			'credentials in the URL' => ['rtsp://user:pass@cam.example.com/new', 'The stream URL is not valid.'],
		];
	}

	#[DataProvider('wrongUrls')]
	public function testAWrongUrlChangesNothing(string $url, string $message): void
	{
		$this->actingAs(2);

		$this->assertError($this->edit(['stream_url' => $url, 'stream_use_auth' => '1']), $message);

		static::assertSame(self::OLD_URL, $this->metadata()['stream_url']);
		static::assertSame('urlaub.jpg', $this->databaseValue('SELECT filename FROM mediapool_files WHERE media_id = ?', self::STREAM));
	}

	public function testTheStreamOfAnotherUserIsNotEdited(): void
	{
		$this->actingAs(2);
		$this->storeStream(self::PRIVATE, []);

		try
		{
			$this->edit(['stream_url' => self::NEW_URL], self::PRIVATE);
			static::fail('Expected a rejection by the ACL');
		}
		catch (AccessDeniedException)
		{
			static::assertSame(self::OLD_URL, $this->metadata(self::PRIVATE)['stream_url']);
		}
	}

	public function testAnotherMediumGetsNoStreamData(): void
	{
		$this->actingAs(2);

		$this->assertSuccess($this->edit(['stream_url' => self::NEW_URL], self::PICTURE));

		static::assertSame([], $this->metadata(self::PICTURE));
	}

	/**
	 * The edit dialog has to know whether its checkbox is set, not more.
	 */
	public function testTheBrowserOnlyKnowsWhetherThereAreCredentials(): void
	{
		$this->actingAs(2);

		$info = fn(): array => $this->json($this->controller->getInfo($this->request('GET'), $this->newResponse(), ['media_id' => self::STREAM]))['media']['metadata'];
		static::assertTrue($info()['stream_use_auth'] ?? null);

		$this->storeStream(self::STREAM, []);
		static::assertFalse($info()['stream_use_auth'] ?? null);
	}

	/**
	 * Playlist 1 plays the stream, playlist 2 another medium. Both were not changed since 2025.
	 */
	private function storePlaylists(): void
	{
		foreach ([1 => self::STREAM, 2 => self::PICTURE] as $playlistId => $mediaId)
		{
			$this->connection->executeStatement("INSERT INTO playlists (playlist_id, UID, playlist_name) VALUES (?, 2, 'Test')", [$playlistId]);
			$this->connection->executeStatement('INSERT INTO playlists_items (playlist_id, UID, file_resource) SELECT ?, 2, checksum FROM mediapool_files WHERE media_id = ?', [$playlistId, $mediaId]);
		}
		// it sets the current time with every update, so there would be no old playlist. The triggers of the items stay
		$this->connection->executeStatement('DROP TRIGGER update_playlists_last_update');
		$this->connection->executeStatement("UPDATE playlists SET last_update = '2025-01-01 00:00:00'");
	}

	/**
	 * @return list<int> the playlists which have to be exported again
	 */
	private function changedPlaylists(): array
	{
		return array_map(intval(...), $this->connection->fetchFirstColumn("SELECT playlist_id FROM playlists WHERE last_update > '2025-01-01 00:00:00'"));
	}

	public function testOnlyThePlaylistsWithTheStreamHaveToBeExportedAgain(): void
	{
		$this->actingAs(2);
		$this->storePlaylists();

		$this->assertSuccess($this->edit(['stream_url' => self::NEW_URL, 'stream_use_auth' => '1', 'stream_auth_username' => 'admin', 'stream_auth_password' => 'secret']));

		static::assertSame([1], $this->changedPlaylists());
	}

	public function testANewNameChangesNeitherTheStreamNorThePlaylists(): void
	{
		$this->actingAs(2);
		$this->storePlaylists();
		$before = $this->metadata();

		$this->assertSuccess($this->edit([]));

		static::assertSame('Cam 1', $this->databaseValue('SELECT filename FROM mediapool_files WHERE media_id = ?', self::STREAM));
		static::assertSame($before, $this->metadata());
		static::assertSame([], $this->changedPlaylists());
	}

	/**
	 * The edit dialog always sends the URL, also when only the name was changed.
	 */
	public function testAnUnchangedStreamNeedsNoNewExport(): void
	{
		$this->actingAs(2);
		$this->storePlaylists();

		$this->assertSuccess($this->edit(['stream_url' => self::OLD_URL, 'stream_use_auth' => '1']));

		static::assertSame([], $this->changedPlaylists());
	}
}
