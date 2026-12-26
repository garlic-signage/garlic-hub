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

namespace Tests\Unit\Modules\Playlists\Services;

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Framework\Exceptions\ModuleException;
use App\Framework\Exceptions\TranslatableModuleException;
use App\Modules\Auth\UserSession;
use App\Modules\Playlists\Repositories\ItemsRepository;
use App\Modules\Playlists\Services\AclValidator;
use App\Modules\Playlists\Services\PlaylistMetricsCalculator;
use Doctrine\DBAL\Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class PlaylistMetricsCalculatorTest extends TestCase
{
	private ItemsRepository&Stub $itemsRepositoryStub;
	private AclValidator&Stub $aclValidatorStub;
	private Config&Stub $configStub;
	private UserSession&Stub $userSessionStub;
	private PlaylistMetricsCalculator $calculator;

	/**
	 * @throws \PHPUnit\Framework\MockObject\Exception
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->itemsRepositoryStub = $this->createStub(ItemsRepository::class);
		$this->aclValidatorStub = $this->createStub(AclValidator::class);
		$this->configStub = $this->createStub(Config::class);
		$this->userSessionStub = $this->createStub(UserSession::class);

		$this->calculator = new PlaylistMetricsCalculator($this->itemsRepositoryStub, $this->aclValidatorStub, $this->configStub, $this->userSessionStub);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculateFromItemsProcessesMetrics(): void
	{
		$playlist = ['UID' => 1, 'shuffle' => 0, 'time_limit' => 0];
		$items = [
			['flags' => 0, 'item_filesize' => 100, 'item_duration' => 30, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 200, 'item_duration' => 40, 'UID' => 2]
		];

		$metrics = $this->calculator->calculateFromItems($playlist, $items);

		static::assertSame(2, $metrics->countEntries);
		static::assertSame(300, $metrics->fileSize);
		static::assertSame(70, $metrics->duration);
		static::assertSame(30, $metrics->ownerDuration);

		$expectedMetrics = [
			'count_items'       => 2,
			'count_owner_items' => 1,
			'filesize'          => 300,
			'duration'          => 70,
			'owner_duration'    => 30
		];
		$frontendMetrics =  $metrics->toFrontendArray();

		static::assertSame($expectedMetrics, $frontendMetrics);

	}

	/**
	 * It is not played, but the player loads its file.
	 */
	#[Group('units')]
	public function testOfADisabledItemOnlyTheSizeCounts(): void
	{
		$items = [
			['flags' => 6, 'item_filesize' => 100, 'item_duration' => 30, 'UID' => 1],
			['flags' => 1, 'item_filesize' => 200, 'item_duration' => 40, 'UID' => 1]
		];

		$metrics = $this->calculator->calculateFromItems(['UID' => 1, 'shuffle' => 0, 'time_limit' => 0], $items);

		static::assertSame(['count_items' => 1, 'count_owner_items' => 1, 'filesize' => 300, 'duration' => 30, 'owner_duration' => 30], $metrics->toFrontendArray());
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculateFromItemsAdjustsMetricsWithShuffle(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0,  'shuffle' => 1, 'shuffle_picking' => 1];
		$items = [
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 1],
		];

		$metrics = $this->calculator->calculateFromItems($playlist, $items);

		$expectedMetrics = [
			'count_items'       => 3,
			'count_owner_items' => 3,
			'filesize'          => 450,
			'duration'          => 50,
			'owner_duration'    => 50
		];
		$frontendMetrics =  $metrics->toFrontendArray();
		static::assertSame($expectedMetrics, $frontendMetrics);
	}

	/**
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 */
	#[Group('units')]
	public function testCalculateFromItemsAdjustsMetricsWithShuffle2(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0,  'shuffle' => 1, 'shuffle_picking' => 6];
		$items = [
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 1],
		];

		$metrics = $this->calculator->calculateFromItems($playlist, $items);


		$expectedMetrics = [
			'count_items'       => 3,
			'count_owner_items' => 3,
			'filesize'          => 450,
			'duration'          => 150,
			'owner_duration'    => 150
		];
		$frontendMetrics =  $metrics->toFrontendArray();
		static::assertSame($expectedMetrics, $frontendMetrics);
	}

	/**
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 */
	#[Group('units')]
	public function testCalculateFromItemsAdjustsMetricsWithShuffle3(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0,  'shuffle' => 1, 'shuffle_picking' => 1];
		$items = [
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 2],
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 2],
			['flags' => 0, 'item_filesize' => 150, 'item_duration' => 50, 'UID' => 2],
		];

		$metrics = $this->calculator->calculateFromItems($playlist, $items);

		$expectedMetrics = [
			'count_items'       => 3,
			'count_owner_items' => 0,
			'filesize'          => 450,
			'duration'          => 50,
			'owner_duration'    => 0
		];

		$frontendMetrics =  $metrics->toFrontendArray();
		static::assertSame($expectedMetrics, $frontendMetrics);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 */
	#[Group('units')]
	public function testCalculateFromItemsThrowsExceptionWhenTimeLimitExceeded(): void
	{
		$playlist = ['UID' => 1, 'playlist_name' => 'Test Playlist', 'time_limit' => 60, 'shuffle' => 0];
		$items = [
			['flags' => 0, 'item_filesize' => 100, 'item_duration' => 70, 'UID' => 1]
		];
		$this->userSessionStub->method('getUID')->willReturn(1);
		$this->aclValidatorStub->method('isSimpleAdmin')->willReturnMap([[1, false]]);

		try
		{
			$this->calculator->calculateFromItems($playlist, $items);
			static::fail('The time limit is exceeded, an exception was expected.');
		}
		catch (TranslatableModuleException $e)
		{
			static::assertSame('time_limit_exceeded', $e->getTranslationKey());
			static::assertSame(['time_limit' => 60, 'playlist_name' => 'Test Playlist'], $e->getReplacements());
		}
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculateFromPlaylistData(): void
	{
		$playlist = ['playlist_id' => 5, 'UID' => 1, 'shuffle' => 0, 'time_limit' => 0];
		$expectedMetrics = [
			'count_items' => 3,
			'count_owner_items' => 2,
			'filesize' => 450,
			'duration' => 120,
			'owner_duration' => 80
		];

		$this->itemsRepositoryStub->method('sumAndCountMetricsByPlaylistIdAndOwner')
			->willReturnMap([[5, 1, $expectedMetrics]]);

		$metrics = $this->calculator->calculateFromPlaylistData($playlist);
		$frontendMetrics =  $metrics->toFrontendArray();
		static::assertSame($expectedMetrics, $frontendMetrics);

	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculateFromPlaylistDataHandlesEmptyPlaylist(): void
	{
		$playlist = [];

		// an empty playlist results in empty metrics
		$metrics = $this->calculator->calculateFromPlaylistData($playlist);

		$expectedMetrics = [
			'count_items' => 0,
			'count_owner_items' => 0,
			'filesize' => 0,
			'duration' => 0,
			'owner_duration' => 0
		];

		static::assertSame($expectedMetrics, $metrics->toFrontendArray());

		$expectedMetrics2 = [
			'filesize' => 0,
			'duration' => 0,
			'owner_duration' => 0
		];
		static::assertSame($expectedMetrics2, $metrics->toPlaylistTableArray());
	}

	/**
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 */
	#[Group('units')]
	public function testCalculateRemainingMediaDurationWithoutTimeLimit(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0];
		$media = ['metadata' => ['duration' => 50]];

		$result = $this->calculator->calculateRemainingMediaDuration($playlist, $media);

		static::assertSame(50, $result);
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculateRemainingMediaDurationExceedsTimeLimitPartially(): void
	{
		$playlist = ['playlist_id' => 5, 'UID' => 1, 'shuffle' => 0, 'time_limit' => 100];
		$media    = ['metadata' => ['duration' => 60]];
		$expectedMetrics = [
			'count_items' => 2,
			'count_owner_items' => 2,
			'filesize' => 450,
			'duration' => 100,
			'owner_duration' => 80
		];
		$this->itemsRepositoryStub->method('sumAndCountMetricsByPlaylistIdAndOwner')
			->willReturnMap([[5, 1, $expectedMetrics]]);

		$this->userSessionStub->method('getUID')->willReturn(1);
		$this->aclValidatorStub->method('isSimpleAdmin')->willReturnMap([[1, false]]);

		$result = $this->calculator->calculateRemainingMediaDuration($playlist, $media);

		static::assertSame(20, $result); // Expected remaining time
	}

	/**
	 * @throws ModuleException
	 * @throws CoreException
	 * @throws Exception
	 */
	#[Group('units')]
	public function testCalculateRemainingMediaDurationExceedsTimeLimitFull(): void
	{
		$playlist = ['playlist_id' => 5, 'UID' => 1, 'shuffle' => 0, 'time_limit' => 100];
		$media    = ['metadata' => ['duration' => 60]];
		$expectedMetrics = [
			'count_items' => 2,
			'count_owner_items' => 2,
			'filesize' => 450,
			'duration' => 100,
			'owner_duration' => 100
		];
		$this->itemsRepositoryStub->method('sumAndCountMetricsByPlaylistIdAndOwner')
			->willReturnMap([[5, 1, $expectedMetrics]]);

		$this->userSessionStub->method('getUID')->willReturn(1);
		$this->aclValidatorStub->method('isSimpleAdmin')->willReturnMap([[1, false]]);

		$result = $this->calculator->calculateRemainingMediaDuration($playlist, $media);


		static::assertSame(0, $result); // Expected remaining time
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculateRemainingMediaDurationHandlesDefaultDuration(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0];
		$media = ['metadata' => []]; // No duration metadata


		$this->configStub->method('getConfigValue')->willReturnMap([['duration', 'playlists', 'Defaults', '15']]);

		$result = $this->calculator->calculateRemainingMediaDuration($playlist, $media);
		static::assertSame(15, $result);
	}

	/**
	 * A calculation must not depend on a previous one, the calculator keeps no state.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testCalculationsAreIndependent(): void
	{
		$playlist = ['UID' => 1, 'shuffle' => 0, 'time_limit' => 0];

		$first  = $this->calculator->calculateFromItems($playlist, [['flags' => 0, 'item_filesize' => 100, 'item_duration' => 30, 'UID' => 1]]);
		$second = $this->calculator->calculateFromItems($playlist, [['flags' => 0, 'item_filesize' => 5, 'item_duration' => 7, 'UID' => 2]]);

		static::assertSame(['filesize' => 100, 'duration' => 30, 'owner_duration' => 30], $first->toPlaylistTableArray());
		static::assertSame(['filesize' => 5, 'duration' => 7, 'owner_duration' => 0], $second->toPlaylistTableArray());
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testAnAdminMayExceedTheTimeLimit(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 60, 'shuffle' => 0];
		$this->userSessionStub->method('getUID')->willReturn(9);
		$this->aclValidatorStub->method('isSimpleAdmin')->willReturnMap([[9, true]]);

		$metrics = $this->calculator->calculateFromItems($playlist, [['flags' => 0, 'item_filesize' => 1, 'item_duration' => 70, 'UID' => 1]]);

		static::assertSame(70, $metrics->ownerDuration);
		static::assertSame(500, $this->calculator->calculateRemainingDuration($playlist, 500));
	}

	/**
	 * Videos have durations with decimals, every item is rounded before the sum.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testDurationsWithDecimalsAreRoundedPerItem(): void
	{
		$playlist = ['UID' => 1, 'shuffle' => 0, 'time_limit' => 0];
		$items    = [
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10.4, 'UID' => 2],
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10.5, 'UID' => 1],
		];

		$metrics = $this->calculator->calculateFromItems($playlist, $items);

		static::assertSame(21, $metrics->duration);
		static::assertSame(11, $metrics->ownerDuration);
	}

	/**
	 * Items with default values come without playlist id: no query then.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testAPlaylistWithoutIdIsNotQueried(): void
	{
		$itemsRepositoryMock = $this->createMock(ItemsRepository::class);
		$itemsRepositoryMock->expects($this->never())->method('sumAndCountMetricsByPlaylistIdAndOwner');
		$calculator = new PlaylistMetricsCalculator($itemsRepositoryMock, $this->aclValidatorStub, $this->configStub, $this->userSessionStub);

		$metrics = $calculator->calculateFromPlaylistData(['UID' => 1, 'shuffle' => 0, 'time_limit' => 0]);

		static::assertSame(['filesize' => 0, 'duration' => 0, 'owner_duration' => 0], $metrics->toPlaylistTableArray());
	}

	/**
	 * Without items the sums are null, and the database may give the numbers as text.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testSumsOfTheDatabaseAreNumbers(): void
	{
		$playlist = ['playlist_id' => 5, 'UID' => 1, 'shuffle' => 0, 'time_limit' => 0];
		$this->itemsRepositoryStub->method('sumAndCountMetricsByPlaylistIdAndOwner')->willReturnOnConsecutiveCalls(
			['count_items' => 0, 'count_owner_items' => 0, 'filesize' => null, 'duration' => null, 'owner_duration' => null],
			['count_items' => '3', 'count_owner_items' => '2', 'filesize' => '450', 'duration' => '120.6', 'owner_duration' => '80'],
			[]
		);

		static::assertSame(['count_items' => 0, 'count_owner_items' => 0, 'filesize' => 0, 'duration' => 0, 'owner_duration' => 0], $this->calculator->calculateFromPlaylistData($playlist)->toFrontendArray());
		static::assertSame(['count_items' => 3, 'count_owner_items' => 2, 'filesize' => 450, 'duration' => 120, 'owner_duration' => 80], $this->calculator->calculateFromPlaylistData($playlist)->toFrontendArray());
		static::assertSame(['count_items' => 0, 'count_owner_items' => 0, 'filesize' => 0, 'duration' => 0, 'owner_duration' => 0], $this->calculator->calculateFromPlaylistData($playlist)->toFrontendArray());
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testMediaDurationIsRoundedAndZeroTakesTheDefault(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0];
		$this->configStub->method('getConfigValue')->willReturnMap([['duration', 'playlists', 'Defaults', '15']]);

		static::assertSame(10, $this->calculator->calculateRemainingMediaDuration($playlist, ['metadata' => ['duration' => 10.4]]));
		static::assertSame(11, $this->calculator->calculateRemainingMediaDuration($playlist, ['metadata' => ['duration' => 10.5]]));
		static::assertSame(15, $this->calculator->calculateRemainingMediaDuration($playlist, ['metadata' => ['duration' => 0]]));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testTheRemainingDurationIsZeroWhenTheLimitIsReached(): void
	{
		$playlist = ['playlist_id' => 5, 'UID' => 1, 'shuffle' => 0, 'time_limit' => 100];
		$this->itemsRepositoryStub->method('sumAndCountMetricsByPlaylistIdAndOwner')
			->willReturn(['count_items' => 1, 'count_owner_items' => 1, 'filesize' => 1, 'duration' => 100, 'owner_duration' => 100]);
		$this->userSessionStub->method('getUID')->willReturn(1);
		$this->aclValidatorStub->method('isSimpleAdmin')->willReturn(false);

		static::assertSame(0, $this->calculator->calculateRemainingDuration($playlist, 0));
		static::assertSame(0, $this->calculator->calculateRemainingDuration($playlist, 30));
	}

	/**
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testAShuffledPlaylistWithoutItemsHasNoDuration(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0, 'shuffle' => 1, 'shuffle_picking' => 2];

		$metrics = $this->calculator->calculateFromItems($playlist, []);

		static::assertSame(['filesize' => 0, 'duration' => 0, 'owner_duration' => 0], $metrics->toPlaylistTableArray());
	}

	/**
	 * Picking 0 plays all items once.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testShufflePickingZeroPlaysAllItems(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0, 'shuffle' => 1, 'shuffle_picking' => 0];
		$items    = [
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 20, 'UID' => 2],
		];

		$metrics = $this->calculator->calculateFromItems($playlist, $items);

		static::assertSame(30, $metrics->duration);
		static::assertSame(10, $metrics->ownerDuration);
	}

	/**
	 * The shuffled duration is the average per item times the picked items, the owner duration the expected
	 * share of the owner: one of four items of 30 seconds is picked with 1/4, so 7.5 seconds.
	 *
	 * @throws CoreException
	 * @throws Exception
	 * @throws ModuleException
	 */
	#[Group('units')]
	public function testShuffledDurationsAreRounded(): void
	{
		$playlist = ['UID' => 1, 'time_limit' => 0, 'shuffle' => 1, 'shuffle_picking' => 1];

		$half  = $this->calculator->calculateFromItems($playlist, [
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10, 'UID' => 2],
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 15, 'UID' => 2],
		]);
		$owner = $this->calculator->calculateFromItems($playlist, [
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 30, 'UID' => 1],
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10, 'UID' => 2],
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10, 'UID' => 2],
			['flags' => 0, 'item_filesize' => 1, 'item_duration' => 10, 'UID' => 2],
		]);

		static::assertSame(13, $half->duration);
		static::assertSame(15, $owner->duration);
		static::assertSame(8, $owner->ownerDuration);
	}
}
