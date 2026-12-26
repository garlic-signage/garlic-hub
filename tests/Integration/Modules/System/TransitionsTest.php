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

namespace Tests\Integration\Modules\System;

use App\Framework\Config\Config;
use App\Framework\Exceptions\AccessDeniedException;
use App\Framework\TemplateEngine\AdapterInterface;
use App\Framework\TemplateEngine\PageResponse;
use App\Modules\System\Controller\ShowSettingsController;
use App\Shared\Transitions\Transition;
use App\Shared\Transitions\TransitionService;
use App\Shared\Transitions\TransitionStore;
use App\Shared\Transitions\TransitionVariant;
use PHPUnit\Framework\Attributes\Group;
use Psr\Http\Message\ResponseInterface;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;
use Tests\Integration\Support\ContainerTestCase;

/**
 * The tab with the transitions on the settings page. Users: 1 admin (module admin of system), 2 anna without rights.
 */
#[Group('acl')]
class TransitionsTest extends ContainerTestCase
{
	private const array SOFT = ['id' => '', 'name' => 'Soft', 'type' => 'fade', 'duration' => '1.5'];
	private const array WIPE = ['id' => '', 'name' => 'Wipe <b>', 'type' => 'barWipe', 'variant' => 'topToBottom', 'duration' => '0.8'];
	private const array BLACK = ['id' => '', 'name' => 'Black', 'type' => 'fadeColor', 'color' => '#000000', 'duration' => '2'];

	protected function setUp(): void
	{
		parent::setUp();
		$this->loadFixture('acl/users.sql');
	}

	/**
	 * @param array<mixed> $rows
	 */
	private function store(array $rows, string $default = '', int $UID = 1): ResponseInterface
	{
		$this->actingAs($UID);
		$request = new ServerRequestFactory()->createServerRequest('POST', '/system/transitions')->withParsedBody(['transitions' => $rows, 'default' => $default]);

		return $this->container->get(ShowSettingsController::class)->storeTransitions($request, new Response());
	}

	/**
	 * @return array{array<int,string>,int} the names by id and the id of the default
	 */
	private function stored(): array
	{
		$list = $this->container->get(TransitionStore::class)->load();

		return [array_column(array_map(static fn(Transition $transition): array => $transition->toValues(), $list->transitions), 'name', 'id'), $list->defaultId];
	}

	public function testThereAreNoTransitionsUntilTheAdminDefinesThem(): void
	{
		static::assertSame([[], 0], $this->stored());
	}

	public function testTheAdminDefinesChangesAndDeletesTransitions(): void
	{
		$response = $this->store(['new1' => self::SOFT, 'new2' => self::WIPE, 'new3' => self::BLACK], 'new2');
		static::assertSame('/system/settings#transitions', $response->getHeaderLine('Location'));
		static::assertSame([[1 => 'Soft', 2 => 'Wipe <b>', 3 => 'Black'], 2], $this->stored());

		// 3 is deleted, its id is not used again
		$this->store(['1' => ['id' => '1', 'name' => 'Softer'] + self::SOFT, '2' => ['id' => '2'] + self::WIPE], '1');
		static::assertSame([[1 => 'Softer', 2 => 'Wipe <b>'], 1], $this->stored());
		$this->store(['1' => ['id' => '1'] + self::SOFT, 'new1' => self::BLACK, 'x' => ['id' => '99'] + self::WIPE, 'y' => ['id' => '1'] + self::WIPE]);
		static::assertSame([[1 => 'Soft', 4 => 'Black', 5 => 'Wipe <b>', 6 => 'Wipe <b>'], 0], $this->stored());
	}

	public function testNothingIsStoredWhenOneIsInvalid(): void
	{
		$this->store(['new1' => self::SOFT], 'new1');

		$this->store(['1' => ['id' => '1', 'name' => 'Changed'] + self::SOFT, 'new1' => ['duration' => '0'] + self::WIPE]);
		static::assertSame([[1 => 'Soft'], 1], $this->stored());
		$this->store(['text']);
		static::assertSame([[1 => 'Soft'], 1], $this->stored());
	}

	public function testOnlyTheAdminDefinesTransitions(): void
	{
		$this->store(['new1' => self::SOFT], '', 2);
		static::assertSame([[], 0], $this->stored());

		$this->expectException(AccessDeniedException::class);
		$this->container->get(TransitionService::class)->save(2, ['new1' => self::SOFT], '');
	}

	public function testTheDirectionOfAStoredWipeIsItsVariant(): void
	{
		$file = $this->container->get(Config::class)->getPaths('settingsOverrideDir') . '/transitions.json';
		@mkdir(dirname($file), 0775, true);
		file_put_contents($file, '{"default":1,"next_id":3,"transitions":[
			{"id":1,"name":"Wipe","type":"barWipe","direction":"rightToLeft","color":"#000000","duration":0.5},
			{"id":2,"name":"Clock","type":"clockWipe","direction":"leftToRight","color":"#000000","duration":0.5}]}');

		$list = $this->container->get(TransitionStore::class)->load();
		static::assertSame([TransitionVariant::RIGHT_TO_LEFT, TransitionVariant::CLOCKWISE_TWELVE], array_map(static fn(Transition $transition): ?TransitionVariant => $transition->variant, $list->transitions));
	}

	public function testThePageShowsTheTransitionsAfterThePlaylists(): void
	{
		$this->store(['new1' => self::SOFT, 'new2' => self::WIPE, 'new3' => ['type' => 'clockWipe', 'variant' => 'clockwiseNine', 'reverse' => '1'] + self::SOFT], 'new2');

		$response = $this->container->get(ShowSettingsController::class)->show(new ServerRequestFactory()->createServerRequest('GET', '/system/settings'), new Response());
		static::assertInstanceOf(PageResponse::class, $response);
		static::assertSame(['users', 'mediapool', 'player', 'playlists', 'transitions', 'system'], array_column($response->getTemplateData()['tabs'], 'MODULE'));

		$html = $this->container->get(AdapterInterface::class)->render($response->getTemplate(), $response->getTemplateData());
		static::assertSame(1, substr_count($html, 'action="/system/transitions"'));
		static::assertStringContainsString('name="transitions[2][name]" value="Wipe &lt;b&gt;"', $html);
		static::assertStringContainsString('<input type="radio" name="default" value="2" checked', $html);
		static::assertStringContainsString('<option value="topToBottom" selected>', $html);
		static::assertStringContainsString('<option value="clockwiseNine" selected>', $html);
		static::assertStringContainsString('name="transitions[3][reverse]" value="1" checked data-type="irisWipe clockWipe snakeWipe barnDoorWipe ellipseWipe diagonalWipe"', $html);
		// every text is translated
		static::assertDoesNotMatchRegularExpression('/transition_(type|variant)_/', $html);
		static::assertStringContainsString('name="transitions[new][name]" value=""', $html);
	}
}
