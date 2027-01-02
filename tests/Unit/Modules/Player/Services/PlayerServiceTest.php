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

namespace Tests\Unit\Modules\Player\Services;

use App\Framework\Database\BaseRepositories\Transactions;
use App\Modules\Auth\UserSession;
use App\Modules\Player\Repositories\PlayerRepository;
use App\Modules\Player\Services\AclValidator;
use App\Modules\Player\Services\PlayerService;
use App\Modules\Player\Services\PlayerTokenService;
use App\Modules\Playlists\Services\PlaylistsService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;

/**
 * The rights and the changes of the players are tested with the real database in
 * tests/Integration/Modules/Player/Services (PlayerAccessTest, PlayerManagementTest).
 * Here is what the database of the tests does not show: a query without a result, numbers which come as text,
 * and what the service asks the repository and the rights for.
 */
class PlayerServiceTest extends TestCase
{
	#[Group('units')]
	public function testTheDashboardWithoutAResultOfTheDatabaseIsZero(): void
	{
		$repository = $this->createStub(PlayerRepository::class);
		$repository->method('findAllForDashboard')->willReturn([]);
		$service = new PlayerService($repository, $this->createStub(PlaylistsService::class), $this->createStub(AclValidator::class), $this->createStub(UserSession::class), $this->createStub(AclGrantService::class), $this->createStub(Transactions::class), $this->createStub(PlayerTokenService::class));

		static::assertSame(['active' => 0, 'inactive' => 0, 'pending' => 0], $service->findAllForDashboard());
	}

	/**
	 * The database gives the sums as text, NULL when there is no player of a kind.
	 */
	#[Group('units')]
	public function testTheDashboardHasNumbers(): void
	{
		$repository = $this->createStub(PlayerRepository::class);
		$repository->method('findAllForDashboard')->willReturn(['active' => '2', 'inactive' => null, 'pending' => '1']);
		$service = new PlayerService($repository, $this->createStub(PlaylistsService::class), $this->createStub(AclValidator::class), $this->createStub(UserSession::class), $this->createStub(AclGrantService::class), $this->createStub(Transactions::class), $this->createStub(PlayerTokenService::class));

		static::assertSame(['active' => 2, 'inactive' => 0, 'pending' => 1], $service->findAllForDashboard());
	}

	#[Group('units')]
	public function testTheModuleAdminCountsAllPlayers(): void
	{
		$validator = $this->createStub(AclValidator::class);
		$validator->method('isModuleAdmin')->willReturn(true);
		$repository = $this->createMock(PlayerRepository::class);
		$repository->expects($this->once())->method('findAllForDashboard')->with()->willReturn(['active' => '5', 'inactive' => '0', 'pending' => '0']);

		static::assertSame(['active' => 5, 'inactive' => 0, 'pending' => 0], $this->createService($repository, $validator)->findAllForDashboard());
	}

	/**
	 * The list of the players is empty for a sub admin until his scope comes with the Enterprise edition.
	 */
	#[Group('units')]
	public function testTheSubAdminCountsNoPlayers(): void
	{
		$validator = $this->createStub(AclValidator::class);
		$validator->method('isSubAdmin')->willReturn(true);
		$repository = $this->createMock(PlayerRepository::class);
		$repository->expects($this->never())->method('findAllForDashboard');

		static::assertSame(['active' => 0, 'inactive' => 0, 'pending' => 0], $this->createService($repository, $validator)->findAllForDashboard());
	}

	#[Group('units')]
	public function testAUserCountsHisOwnAndTheSharedPlayers(): void
	{
		$validator = $this->createMock(AclValidator::class);
		$validator->method('isModuleAdmin')->willReturn(false);
		$validator->method('isSubAdmin')->willReturn(false);
		$validator->expects($this->once())->method('findSharedUnitIds')->with(7, AclSections::EDITOR)->willReturn(['3', '4']);
		$repository = $this->createMock(PlayerRepository::class);
		$repository->expects($this->once())->method('findAllForDashboard')->with(7, $this->identicalTo([3, 4]))->willReturn(['active' => '1', 'inactive' => '1', 'pending' => '0']);

		static::assertSame(['active' => 1, 'inactive' => 1, 'pending' => 0], $this->createService($repository, $validator, 7)->findAllForDashboard());
	}

	/**
	 * A player which is an own and a shared one is asked for once, the ids of the shares are text.
	 */
	#[Group('units')]
	public function testTheEditablePlayersAreTheOwnAndTheSharedOnes(): void
	{
		$validator = $this->createStub(AclValidator::class);
		$validator->method('findSharedUnitIds')->willReturn(['2', '3']);
		$repository = $this->createMock(PlayerRepository::class);
		$repository->method('findIdsByOwner')->willReturn([1, 2]);
		$repository->expects($this->once())->method('findByName')->with('Lobby', $this->identicalTo([1, 2, 3]))->willReturn([['player_id' => '3', 'player_name' => 'Lobby']]);

		static::assertSame([['id' => 3, 'name' => 'Lobby']], $this->createService($repository, $validator, 7)->findEditableByName('Lobby'));
	}

	/**
	 * @return array<string,array{array<string,mixed>,array{UID:int,company_id:int}}> the player, the owner for the check
	 */
	public static function ownerProvider(): array
	{
		return [
			'numbers as text'    => [['UID' => '5', 'company_id' => '3'], ['UID' => 5, 'company_id' => 3]],
			'without a company'  => [['UID' => 5, 'company_id' => null], ['UID' => 5, 'company_id' => 0]],
		];
	}

	/**
	 * A sub admin is admin of the players of his companies only: the rights need the owner and the company.
	 *
	 * @param array<string,mixed> $player
	 * @param array{UID:int,company_id:int} $owner
	 * @throws \Exception
	 */
	#[Group('units')]
	#[DataProvider('ownerProvider')]
	public function testTheRightsOfAnAdminAreCheckedForTheOwnerAndHisCompany(array $player, array $owner): void
	{
		$validator = $this->createMock(AclValidator::class);
		$validator->expects($this->exactly(2))->method('isAdmin')->with(7, $this->identicalTo($owner))->willReturn(true);
		$repository = $this->createStub(PlayerRepository::class);
		$repository->method('findFirstById')->willReturn($player);
		$repository->method('findFirstWithUserName')->willReturn($player);
		$service = $this->createService($repository, $validator, 7);

		static::assertTrue($service->isAdminOf($player));
		static::assertTrue($service->fetchMasterData(1)['can_change_owner']);
	}

	/**
	 * The owner was deleted meanwhile: no user has the UID 0, so nobody is taken for the owner.
	 *
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testAPlayerWithoutAnOwnerBelongsToNobody(): void
	{
		$validator = $this->createMock(AclValidator::class);
		$validator->expects($this->once())->method('isAdmin')->with(7, $this->identicalTo(['UID' => 0, 'company_id' => 0]))->willReturn(false);
		$repository = $this->createStub(PlayerRepository::class);
		$repository->method('findFirstById')->willReturn(['UID' => 5]);
		$repository->method('findFirstWithUserName')->willReturn([]);

		static::assertFalse($this->createService($repository, $validator, 7)->fetchMasterData(1)['can_change_owner']);
	}

	/**
	 * @return array<string,array{int}>
	 */
	public static function deletedProvider(): array
	{
		return ['deleted' => [1], 'nothing was deleted' => [0]];
	}

	/**
	 * The shares go only with the player.
	 *
	 * @throws \Exception
	 */
	#[Group('units')]
	#[DataProvider('deletedProvider')]
	public function testTheSharesGoOnlyWithADeletedPlayer(int $deleted): void
	{
		$repository = $this->createStub(PlayerRepository::class);
		$repository->method('findFirstById')->willReturn(['player_id' => 4, 'UID' => 5]);
		$repository->method('delete')->willReturn($deleted);
		$grants = $this->createMock(AclGrantService::class);
		$grants->expects($this->exactly($deleted))->method('removeUnitShares')->with('player', [4]);

		static::assertSame($deleted, $this->createService($repository, $this->createStub(AclValidator::class), grants: $grants)->delete(4));
	}

	/**
	 * The answer says whether the playlist is for the intranet, as number also when the database gives text.
	 *
	 * @throws \Exception
	 */
	#[Group('units')]
	public function testAPlaylistInTheIntranetIsReported(): void
	{
		$repository = $this->createStub(PlayerRepository::class);
		$repository->method('findFirstById')->willReturn(['player_id' => 4, 'UID' => 5]);
		$repository->method('update')->willReturn(1);
		$playlists = $this->createStub(PlaylistsService::class);
		$playlists->method('loadUsableById')->willReturn(['playlist_mode' => 'master', 'playlist_name' => 'Lobby', 'is_intranet' => '1']);

		static::assertSame(
			['affected' => 1, 'playlist_name' => 'Lobby', 'is_intranet' => 1],
			$this->createService($repository, $this->createStub(AclValidator::class), playlists: $playlists)->replaceMasterPlaylist(4, 9)
		);
	}

	private function createService(PlayerRepository $repository, AclValidator $validator, int $UID = 1, ?AclGrantService $grants = null, ?PlaylistsService $playlists = null): PlayerService
	{
		$userSession = $this->createStub(UserSession::class);
		$userSession->method('getUID')->willReturn($UID);

		return new PlayerService($repository, $playlists ?? $this->createStub(PlaylistsService::class), $validator, $userSession, $grants ?? $this->createStub(AclGrantService::class), $this->createStub(Transactions::class), $this->createStub(PlayerTokenService::class));
	}
}
