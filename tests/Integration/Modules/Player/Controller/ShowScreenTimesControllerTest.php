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

namespace Tests\Integration\Modules\Player\Controller;

use App\Framework\Helper\Serialization;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\Player\Controller\ShowScreenTimesController;
use App\Shared\Acl\AclGrantService;
use App\Shared\Acl\AclSections;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;

/**
 * The page /player/screen-times/{id}: shown and stored through the real rights and the database.
 */
#[Group('acl')]
class ShowScreenTimesControllerTest extends PlayerControllerTestCase
{
	private const string TIMES = '[{"day":0,"periods":[{"start":"08:00","end":"18:15"}]}]';

	private function show(int $playerId): ResponseInterface
	{
		return $this->container->get(ShowScreenTimesController::class)->show($this->request('GET', '/player/screen-times/' . $playerId), $this->newResponse(), ['player_id' => (string) $playerId]);
	}

	/**
	 * @param array<string,mixed> $body
	 * @return string where it goes on
	 */
	private function store(array $body): string
	{
		return $this->container->get(ShowScreenTimesController::class)->store($this->request('POST', '/player/screen-times', $body), $this->newResponse())->getHeaderLine('Location');
	}

	/**
	 * @return array<string,mixed>
	 */
	private function page(int $playerId): array
	{
		$page = $this->show($playerId);
		static::assertInstanceOf(PageResponse::class, $page);

		return $page->getTemplateData();
	}

	private function message(string $type): string
	{
		return $_SESSION['slimFlash'][$type][0] ?? '';
	}

	public function testTheTimesAreStoredShownAndDeleted(): void
	{
		$this->setPlayer(1, 'model = 6, playlist_id = 1');
		$this->actingAs(2);
		$data = $this->page(1);
		static::assertSame(['', '[]', []], [$data['ACTIVE_CHECKED'], $data['SCREEN_TIMES'], $data['no_playlist']]);
		static::assertSame([0, 6], [$data['day'][0]['DAY'], $data['day'][6]['DAY']]);
		static::assertSame(['Monday', 'Sunday'], [$data['day'][0]['LANG_DAY'], $data['day'][6]['LANG_DAY']]);

		static::assertSame('/player/screen-times/1', $this->store(['player_id' => '1', 'active' => '1', 'screen_times' => self::TIMES]));

		static::assertSame([['day' => 0, 'periods' => [['start' => '08:00', 'end' => '18:15']]]], Serialization::unserializeSecure($this->playerField(1, 'screen_times')));
		$data = $this->page(1);
		static::assertSame(['checked', self::TIMES], [$data['ACTIVE_CHECKED'], $data['SCREEN_TIMES']]);

		$this->store(['player_id' => '1', 'screen_times' => self::TIMES]);
		static::assertNull($this->playerField(1, 'screen_times'));
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function withoutTimes(): array
	{
		return ['nothing' => ['[]'], 'a day without a time' => ['[{"day":0,"periods":[]}]'], 'broken' => ['{']];
	}

	#[DataProvider('withoutTimes')]
	public function testActiveWithoutATimeChangesNothing(string $times): void
	{
		$this->setPlayer(1, 'model = 6');
		$this->actingAs(2);
		$this->store(['player_id' => '1', 'active' => '1', 'screen_times' => self::TIMES]);
		$_SESSION['slimFlash'] = [];

		$this->store(['player_id' => '1', 'active' => '1', 'screen_times' => $times]);

		static::assertNotSame('', $this->message('error'));
		static::assertSame(self::TIMES, $this->page(1)['SCREEN_TIMES']);
	}

	public function testOnlyWhoMayEditThePlayerChangesIt(): void
	{
		$this->setPlayer(3, 'model = 5');
		$this->actingAs(2);
		$body = ['player_id' => '3', 'active' => '1', 'screen_times' => self::TIMES];

		static::assertSame('/player', $this->show(3)->getHeaderLine('Location'));
		static::assertSame('/player', $this->store($body));
		static::assertSame('/player', $this->store(['player_id' => '99'] + $body));
		static::assertNull($this->playerField(3, 'screen_times'));

		$grants = $this->container->get(AclGrantService::class);
		$grants->setRole(1, 2, 'player', AclSections::EDITOR, true);
		$grants->setUnitRole(1, 2, 'player', 3, AclSections::EDITOR);
		static::assertSame('/player/screen-times/3', $this->store($body));
		static::assertNotNull($this->playerField(3, 'screen_times'));
	}

	public function testAnOldIadeaHasNoScreenTimes(): void
	{
		$this->setPlayer(1, 'model = 3');
		$this->actingAs(2);

		static::assertSame('/player', $this->show(1)->getHeaderLine('Location'));
		static::assertSame('/player', $this->store(['player_id' => '1', 'active' => '1', 'screen_times' => self::TIMES]));
	}
}
