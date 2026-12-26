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

namespace Tests\Integration\Modules\Player\Controller;

use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\Exceptions\NotFoundException;
use App\Modules\Player\Controller\PlayerController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;

/**
 * The player endpoints /async/player of the list of players: what the user may do, the data, deleting.
 */
#[Group('acl')]
class PlayerControllerTest extends PlayerControllerTestCase
{
	private PlayerController $controller;

	protected function setUp(): void
	{
		parent::setUp();
		$this->controller = $this->container->get(PlayerController::class);
	}

	/**
	 * @return array<string,mixed>
	 */
	private function rights(int|string $playerId): array
	{
		return $this->json($this->controller->determineRights($this->request('GET', '/async/player/rights'), $this->newResponse(), ['player_id' => (string) $playerId]));
	}

	public function testTheAdminMayChangeAndDeleteAPlayerWithALicence(): void
	{
		$this->setPlayer(3, 'status = 2, licence_id = 1, playlist_id = 1, is_intranet = 1');
		$this->actingAs(1);

		static::assertSame(
			['success' => true, 'can_edit' => true, 'can_delete' => true, 'can_share' => true, 'can_maintain' => true, 'has_reports' => false, 'has_screen_times' => false, 'has_playlist' => true, 'playlist_id' => 1, 'is_intranet' => true,
			 'uuid' => (string) $this->playerField(3, 'uuid'), 'player_name' => (string) $this->playerField(3, 'player_name')],
			$this->rights(3)
		);
	}

	public function testAPlayerWithoutAPlaylistAndNotInTheIntranet(): void
	{
		$this->setPlayer(3, 'status = 2, licence_id = 1');
		$this->actingAs(1);

		$rights = $this->rights(3);

		static::assertFalse($rights['has_playlist']);
		static::assertFalse($rights['is_intranet']);
	}

	/**
	 * @return array<string,array{string}> a state of the player in which nothing is allowed
	 */
	public static function playersWithoutRights(): array
	{
		return [
			'not released'        => ['status = 1, licence_id = 1'],
			'not registered'      => ['status = 0, licence_id = 1'],
			'without a licence'   => ['status = 2, licence_id = 0'],
			'neither'             => ['status = 0, licence_id = 0'],
		];
	}

	#[DataProvider('playersWithoutRights')]
	public function testAPlayerWhichIsNotReleasedOrHasNoLicenceCanNotBeChanged(string $state): void
	{
		$this->setPlayer(3, $state);
		$this->actingAs(1);

		static::assertSame(['success' => true, 'can_edit' => false, 'can_delete' => false, 'can_share' => true], $this->rights(3));
	}

	/**
	 * Asking what a user may do is no error: the answer is "nothing".
	 *
	 * @return array<string,array{int,int|string}> the user and the player
	 */
	public static function nothingAllowed(): array
	{
		return [
			'a player of another user' => [2, 3],
			'an unknown player'        => [1, 999],
			'no id'                    => [1, 0],
			'an id which is text'      => [1, 'abc'],
			'a negative id'            => [1, '-4'],
		];
	}

	#[DataProvider('nothingAllowed')]
	public function testAUserWithoutTheRightGetsNothingAllowedAndNoError(int $user, int|string $playerId): void
	{
		$this->setPlayer(3, 'status = 2, licence_id = 1');
		$this->actingAs($user);

		static::assertSame(['success' => true, 'can_edit' => false, 'can_delete' => false, 'can_share' => false], $this->rights($playerId));
	}

	/**
	 * Without the id of a player the admin gets nothing: also not the first player.
	 */
	public function testWithoutPlayerTheAdminGetsNothing(): void
	{
		$this->setPlayer(1, 'status = 2, licence_id = 1');
		$this->actingAs(1);

		$rights = $this->json($this->controller->determineRights($this->request('GET', '/async/player/rights'), $this->newResponse(), []));

		static::assertSame(['success' => true, 'can_edit' => false, 'can_delete' => false, 'can_share' => false], $rights);
		$this->assertError($this->controller->fetchPlayer($this->request('GET', '/async/player'), $this->newResponse(), []), 'No playerId');
	}

	public function testThePlayerIsGivenToWhoMayChangeIt(): void
	{
		$this->actingAs(1);

		$response = $this->controller->fetchPlayer($this->request('GET', '/async/player/3'), $this->newResponse(), ['player_id' => '3']);

		$data = $this->json($response);
		static::assertTrue($data['success']);
		static::assertSame('Bernds Player', $data['player_name']);
		static::assertSame(3, $data['player_id']);
	}

	public function testThePlayerIsNotGivenToAnotherUser(): void
	{
		$this->actingAs(2);

		$this->expectException(AccessDeniedException::class);
		$this->controller->fetchPlayer($this->request('GET', '/async/player/3'), $this->newResponse(), ['player_id' => '3']);
	}

	public function testAnUnknownPlayerIsNotFound(): void
	{
		$this->actingAs(1);

		$this->expectException(NotFoundException::class);
		$this->controller->fetchPlayer($this->request('GET', '/async/player/999'), $this->newResponse(), ['player_id' => '999']);
	}

	public function testAPlayerWithoutAnIdIsAnError(): void
	{
		$this->actingAs(1);

		$this->assertError($this->controller->fetchPlayer($this->request('GET', '/async/player/0'), $this->newResponse(), ['player_id' => '0']), 'No playerId');
	}

	public function testAnEditorOfASharedPlayerMayChangeButNotDeleteIt(): void
	{
		$this->setPlayer(3, 'status = 2, licence_id = 1');
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'player', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 2, 'player', 3, AclSections::EDITOR);
		$this->actingAs(2);

		$rights = $this->rights(3);
		static::assertTrue($rights['can_edit']);
		static::assertFalse($rights['can_delete']);
		static::assertFalse($rights['can_maintain']);

		$this->expectException(AccessDeniedException::class);
		try
		{
			$this->controller->delete($this->request('DELETE', '/async/player', ['player_id' => '3']), $this->newResponse());
		}
		finally
		{
			static::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM player WHERE player_id = 3'));
		}
	}

	public function testTheOwnerMayChangeButNotDeleteOrMaintainHisPlayer(): void
	{
		$this->setPlayer(3, 'status = 2, licence_id = 1');
		$this->actingAs(3);

		$rights = $this->rights(3);
		static::assertTrue($rights['can_edit']);
		static::assertFalse($rights['can_delete']);
		static::assertFalse($rights['can_share']);
		static::assertFalse($rights['can_maintain']);
	}

	public function testThePlayerIsDeletedByTheAdmin(): void
	{
		$this->actingAs(1);
		$this->connection->executeStatement("INSERT INTO user_vip (UID, vip_name, unit_id) VALUES (2, 'player_viewer', '3')");

		$response = $this->controller->delete($this->request('DELETE', '/async/player', ['player_id' => '3']), $this->newResponse());

		static::assertSame(200, $response->getStatusCode());
		static::assertTrue($this->json($response)['success']);
		static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM player WHERE player_id = 3'));
		static::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM user_vip'), 'The shares go with the player.');
		static::assertSame(3, $this->countPlayers());
	}

	public function testThePlayerIsDeletedWithNumbersFromJson(): void
	{
		$this->actingAs(1);

		$this->controller->delete($this->request('DELETE', '/async/player', ['player_id' => 3]), $this->newResponse());

		static::assertSame(3, $this->countPlayers());
	}

	public function testARequestWithoutABodyDeletesNothing(): void
	{
		$this->actingAs(1);
		$request = new \Slim\Psr7\Factory\ServerRequestFactory()->createServerRequest('DELETE', '/async/player');

		$this->assertError($this->controller->delete($request, $this->newResponse()), 'No playerId');
		static::assertSame(4, $this->countPlayers());
	}

	/**
	 * @return array<string,array{array<string,mixed>}>
	 */
	public static function noPlayerIds(): array
	{
		return [
			'nothing'  => [[]],
			'zero'     => [['player_id' => '0']],
			'a list'   => [['player_id' => ['3']]],
			'text'     => [['player_id' => 'all']],
			'negative' => [['player_id' => '-3']],
			'with sql' => [['player_id' => '3 OR 1=1']],
			'null'     => [['player_id' => null]],
		];
	}

	/**
	 * The id has to be a number: a list is not taken for the player 1.
	 *
	 * @param array<string,mixed> $body
	 */
	#[DataProvider('noPlayerIds')]
	public function testADeleteWithoutAUsablePlayerIdDeletesNothing(array $body): void
	{
		$this->actingAs(1);

		$this->assertError($this->controller->delete($this->request('DELETE', '/async/player', $body), $this->newResponse()), 'No playerId');
		static::assertSame(4, $this->countPlayers());
	}

	public function testAPlayerOfAnotherUserIsNotDeleted(): void
	{
		$this->actingAs(2);

		try
		{
			$this->controller->delete($this->request('DELETE', '/async/player', ['player_id' => '3']), $this->newResponse());
			static::fail('Expected an AccessDeniedException');
		}
		catch (AccessDeniedException)
		{
			static::assertSame(4, $this->countPlayers());
		}
	}

	public function testAnUnknownPlayerIsNotDeleted(): void
	{
		$this->actingAs(1);

		$this->expectException(NotFoundException::class);
		$this->controller->delete($this->request('DELETE', '/async/player', ['player_id' => '999']), $this->newResponse());
	}

	/**
	 * @return list<array{id: int, name: string}>
	 */
	private function found(string $name): array
	{
		return array_values($this->json($this->controller->findByName($this->request('GET', '/async/player/find'), $this->newResponse(), $name === '' ? [] : ['player_name' => $name])));
	}

	private function shareBerndsPlayerWithAnna(): void
	{
		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'player', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 2, 'player', 3, AclSections::EDITOR);
	}

	public function testTheSearchFindsOnlyThePlayersTheUserMayEdit(): void
	{
		$this->shareBerndsPlayerWithAnna();

		$this->actingAs(1);
		static::assertSame([['id' => 1, 'name' => 'Annas Player 1'], ['id' => 2, 'name' => 'Annas Player 2']], $this->found('annas'));
		static::assertCount(4, $this->found(''));

		$this->actingAs(2);
		static::assertSame([['id' => 1, 'name' => 'Annas Player 1'], ['id' => 2, 'name' => 'Annas Player 2'], ['id' => 3, 'name' => 'Bernds Player']], $this->found('Player'));

		$this->actingAs(3);
		static::assertSame([['id' => 3, 'name' => 'Bernds Player']], $this->found('Player'));
	}

	public function testTheMasterDataToCopy(): void
	{
		$this->setPlayer(3, "owner_company = 'Kaffee & Co', location_city = 'Köln', location_data = ?", serialize(['description' => 'Eingang']));
		$this->actingAs(1);

		$data = $this->json($this->controller->fetchMasterData($this->request('GET', '/async/player/master-data/3'), $this->newResponse(), ['player_id' => '3']));

		static::assertSame(['UID' => 3, 'username' => 'bernd'], $data['owner']);
		static::assertEqualsCanonicalizing([
			'owner_company', 'owner_name', 'owner_phone', 'owner_fax', 'owner_mobile', 'owner_email', 'location_description', 'location_name', 'location_street',
			'location_country', 'location_zip', 'location_city', 'location_longitude', 'location_latitude'
		], array_keys($data['master_data']));
		static::assertSame('Kaffee & Co', $data['master_data']['owner_company']);
		static::assertSame('Köln', $data['master_data']['location_city']);
		static::assertSame('Eingang', $data['master_data']['location_description']);
	}

	public function testTheMasterDataOfAPlayerOfAnotherUserAreRefused(): void
	{
		$this->actingAs(2);
		$this->expectException(AccessDeniedException::class);

		$this->controller->fetchMasterData($this->request('GET', '/async/player/master-data/3'), $this->newResponse(), ['player_id' => '3']);
	}
}
