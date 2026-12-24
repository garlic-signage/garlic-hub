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

namespace Tests\Unit\Modules\Player\Reports;

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ReportPeriod;
use App\Modules\Player\Reports\Sources\AnalyticsReportSource;
use ArrayAccess;
use ArrayObject;
use DateTimeImmutable;
use DateTimeZone;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Throwable;

/**
 * The questions to the API of garlic-analytics (its docs/openapi.yaml) and what is made of the answers.
 */
#[Group('units')]
class AnalyticsReportSourceTest extends TestCase
{
	private const string UUID = '3f0cd56c-d511-486a-a8e1-9d2cefd78b3f';

	/** @var ArrayAccess<int,array{request: RequestInterface, response: ResponseInterface|null, error: mixed, options: array<mixed>}>|array<array{request: RequestInterface, response: ResponseInterface|null, error: mixed, options: array<mixed>}> */
	private ArrayAccess|array $history;
	private ReportPeriod $period;

	protected function setUp(): void
	{
		$this->history = new ArrayObject();
		$this->period  = ReportPeriod::of('2026-12-01', '2026-12-02', new DateTimeImmutable('2026-12-24', new DateTimeZone('Europe/Berlin')));
	}

	private function source(Response|Throwable ...$answers): AnalyticsReportSource
	{
		$stack = HandlerStack::create(new MockHandler(array_values($answers)));
		$stack->push(Middleware::history($this->history));

		return new AnalyticsReportSource(new Client(['handler' => $stack]), 'https://analytics.example.com', 'key');
	}

	/**
	 * @param list<array<string,mixed>> $items
	 */
	private function page(array $items, ?int $total = null): Response
	{
		return new Response(200, [], (string) json_encode(['total' => $total ?? count($items), 'limit' => 1000, 'offset' => 0, 'items' => $items]));
	}

	private function sent(int $number = 0): RequestInterface
	{
		$transaction = $this->history[$number] ?? null;
		static::assertNotNull($transaction);

		return $transaction['request'];
	}

	/**
	 * @return array<int|string,mixed>
	 */
	private function query(int $number = 0): array
	{
		parse_str($this->sent($number)->getUri()->getQuery(), $query);

		return $query;
	}

	public function testThePlaysAreAskedForThePlayerAndThePeriod(): void
	{
		$plays = $this->source($this->page([['content_id' => 'abc', 'plays' => 5, 'duration_s' => 50]]))->findPlays(self::UUID, $this->period);

		static::assertSame([['content_id' => 'abc', 'plays' => 5, 'duration_s' => 50]], $plays);
		static::assertSame('/v1/playlog/stats', $this->sent()->getUri()->getPath());
		static::assertSame('Bearer key', $this->sent()->getHeaderLine('Authorization'));
		static::assertEquals(['player_id' => self::UUID, 'from' => '2026-12-01T00:00:00+01:00', 'to' => '2026-12-03T00:00:00+01:00', 'sort' => 'plays', 'order' => 'desc', 'limit' => '1000'], $this->query());
	}

	public function testThePlaysPerDayAreInTheTimeZoneOfTheHub(): void
	{
		static::assertSame(['2026-12-01' => 5], $this->source($this->page([['period' => '2026-12-01', 'plays' => 5, 'duration_s' => 50]]))->findPlaysPerPeriod(self::UUID, $this->period));
		static::assertSame(['day', 'Europe/Berlin'], [$this->query()['resolution'], $this->query()['time_zone']]);
	}

	public function testTheEventsHaveTheirTotalAndASeverityOnlyWhenOneIsChosen(): void
	{
		$event  = ['event_time' => '2026-12-01T10:00:00Z', 'event_type' => 'error', 'event_source' => 'core', 'event_name' => 'start', 'metadata' => []];
		$source = $this->source($this->page([$event], 230), $this->page([]));

		static::assertSame(['total' => 230, 'items' => [$event]], $source->findEvents(self::UUID, $this->period, 'error', 100, 200));
		$source->findEvents(self::UUID, $this->period, '', 100, 0);
		static::assertSame(['error', '200'], [$this->query()['min_type'], $this->query()['offset']]);
		static::assertArrayNotHasKey('min_type', $this->query(1));
	}

	public function testTheSystemReportsAreReadPageByPage(): void
	{
		$report  = ['reported_at' => '2026-12-01T10:00:00Z', 'cpu_usage' => 31, 'memory_used' => null];
		$reports = $this->source($this->page([$report], 2), $this->page([$report], 2))->findSystemReports(self::UUID, $this->period);

		static::assertCount(2, $reports);
		static::assertSame('1000', $this->query(1)['offset']);
		static::assertSame([31, null, null], [$reports[1]['cpu_usage'], $reports[1]['memory_used'], $reports[1]['cpu_temperature']]);
	}

	/**
	 * @return array<string,array{Response|Throwable}>
	 */
	public static function failures(): array
	{
		return [
			'not reachable' => [new ConnectException('Connection refused', new Request('GET', '/'))],
			'wrong key'     => [new Response(401, [], '{"error": "unauthorized"}')],
			'a redirect'    => [new Response(302, ['Location' => 'https://other.example.com'])],
			'another page'  => [new Response(200, [], '<html></html>')],
		];
	}

	#[DataProvider('failures')]
	public function testAServerWhichDoesNotAnswerIsReported(Response|Throwable $answer): void
	{
		$this->expectException(CoreException::class);
		$this->source($answer)->findPlays(self::UUID, $this->period);
	}
}
