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
use App\Modules\Player\Reports\AnalyticsClient;
use App\Modules\Player\Reports\ContentFilter;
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
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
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

		return new AnalyticsReportSource(new AnalyticsClient(new Client(['handler' => $stack]), 'https://analytics.example.com', 'key'));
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

	public function testThePlaysOfPlaylistsAreAskedForAllPlayers(): void
	{
		$source = $this->source(
			$this->page([['content_id' => '2-1-abc', 'plays' => 5, 'duration_s' => 50]], 1001),
			$this->page([['content_id' => '2-9-abc', 'plays' => 1, 'duration_s' => 10]], 1001),
			$this->page([]),
			$this->page([['player_id' => self::UUID, 'plays' => 6, 'duration_s' => 60]]),
			$this->page([['period' => '2026-12-01', 'plays' => 6, 'duration_s' => 60]])
		);

		static::assertSame([['content_id' => '2-1-abc', 'plays' => 5, 'duration_s' => 50], ['content_id' => '2-9-abc', 'plays' => 1, 'duration_s' => 10]], $source->findGroupPlays([self::UUID, 'b'], ContentFilter::ofPlaylists([2, 5]), $this->period));
		static::assertSame([['player_id' => self::UUID, 'plays' => 6, 'duration_s' => 60]], $source->findGroupPlaysPerPlayer([self::UUID], ContentFilter::ofPlaylists([2]), $this->period));
		static::assertSame(['2026-12-01' => 6], $source->findGroupPlaysPerPeriod([self::UUID], ContentFilter::ofPlaylists([2]), $this->period));

		static::assertSame(['POST', '/v1/playlog/stats/group'], [$this->sent()->getMethod(), $this->sent()->getUri()->getPath()]);
		static::assertEquals(
			['player_ids' => [self::UUID, 'b'], 'content_prefixes' => ['2-', '5-'], 'from' => '2026-12-01T00:00:00+01:00', 'to' => '2026-12-03T00:00:00+01:00', 'sort' => 'plays', 'order' => 'desc', 'limit' => 1000, 'offset' => 0],
			json_decode((string) $this->sent()->getBody(), true)
		);
		static::assertStringContainsString('"offset":1000', (string) $this->sent(1)->getBody());
		static::assertSame(['/v1/playlog/stats/group/player', '/v1/playlog/stats/group/period'], [$this->sent(3)->getUri()->getPath(), $this->sent(4)->getUri()->getPath()]);
		static::assertStringContainsString('"resolution":"day","time_zone":"Europe\/Berlin"', (string) $this->sent(4)->getBody());
	}

	public function testThePlaysOfAFileAreAskedByTheEndOfTheId(): void
	{
		static::assertSame([], $this->source($this->page([]))->findGroupPlays([self::UUID], ContentFilter::ofFile('abc'), $this->period));

		$sent = json_decode((string) $this->sent()->getBody(), true);
		static::assertIsArray($sent);
		static::assertSame('abc', $sent['content_suffix']);
		static::assertArrayNotHasKey('content_prefixes', $sent);
	}

	public function testTheSinglePlaysAreAskedPageByPage(): void
	{
		$play = ['content_id' => 'abc', 'start_time' => '2026-12-01T10:00:00Z', 'end_time' => '2026-12-01T10:00:10Z', 'duration_s' => 10];

		static::assertSame(['total' => 230, 'items' => [$play]], $this->source($this->page([$play], 230))->findPlayLog(self::UUID, $this->period, 100, 200));
		static::assertSame('/v1/playlog', $this->sent()->getUri()->getPath());
		static::assertEquals(['player_id' => self::UUID, 'from' => '2026-12-01T00:00:00+01:00', 'to' => '2026-12-03T00:00:00+01:00', 'order' => 'desc', 'limit' => '100', 'offset' => '200'], $this->query());
	}

	/**
	 * @param iterable<mixed> $rows
	 * @return list<mixed>
	 */
	private function rows(iterable $rows): array
	{
		return array_values(iterator_to_array($rows, false));
	}

	public function testTheExportsAreReadFromOneFile(): void
	{
		$csv    = static fn(string $content): Response => new Response(200, ['Content-Type' => 'text/csv; charset=utf-8'], $content);
		$source = $this->source(
			$csv("\"content_id\",\"start_time\",\"end_time\",\"duration_s\"\n\"a\"\"b,c\",\"2026-12-01T10:00:00Z\",\"2026-12-01T10:00:10Z\",10\n"),
			$csv("\"event_time\",\"event_type\",\"event_source\",\"event_name\",\"metadata\"\n\"2026-12-01T10:00:00Z\",\"error\",\"core\",\"load\",\"{\"\"file\"\":\"\"a.jpg\"\"}\"\n"),
			$csv("\"reported_at\",\"cpu_usage\",\"memory_used\"\n\"2026-12-01T10:00:00Z\",31,\n")
		);

		static::assertSame([['content_id' => 'a"b,c', 'start_time' => '2026-12-01T10:00:00Z', 'end_time' => '2026-12-01T10:00:10Z', 'duration_s' => 10]], $this->rows($source->exportPlayLog(self::UUID, $this->period)));
		static::assertSame('/v1/playlog/export', $this->sent()->getUri()->getPath());
		static::assertEquals(['player_id' => self::UUID, 'from' => '2026-12-01T00:00:00+01:00', 'to' => '2026-12-03T00:00:00+01:00', 'order' => 'desc'], $this->query());

		static::assertSame([['event_time' => '2026-12-01T10:00:00Z', 'event_type' => 'error', 'event_source' => 'core', 'event_name' => 'load', 'metadata' => ['file' => 'a.jpg']]], $this->rows($source->exportEvents(self::UUID, $this->period, 'error')));
		static::assertSame(['/v1/eventlog/export', 'error'], [$this->sent(1)->getUri()->getPath(), $this->query(1)['min_type']]);

		$report = $this->rows($source->exportSystemReports(self::UUID, $this->period))[0];
		static::assertIsArray($report);
		static::assertSame([31, null], [$report['cpu_usage'], $report['memory_used']]);
	}

	#[DataProvider('failures')]
	public function testAnExportFailsBeforeTheFirstRow(Response|Throwable $answer): void
	{
		$this->expectException(CoreException::class);
		$this->source($answer)->exportPlayLog(self::UUID, $this->period);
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

	/**
	 * Answers from connects like the API does: sums per hour or the single ones, page by page.
	 *
	 * @param array<int,int> $connects timestamp => refresh
	 */
	private function sourceOf(array $connects): AnalyticsReportSource
	{
		$answer = function (RequestInterface $request) use ($connects): PromiseInterface
		{
			$this->history[] = ['request' => $request, 'response' => null, 'error' => null, 'options' => []];
			parse_str($request->getUri()->getQuery(), $query);
			$from  = strtotime(is_string($query['from']) ? $query['from'] : '');
			$to    = strtotime(is_string($query['to']) ? $query['to'] : '');
			$isRaw = str_ends_with($request->getUri()->getPath(), '/raw');
			$rows  = [];
			foreach ($connects as $time => $refresh)
			{
				if ($time < $from || $time >= $to)
					continue;
				$name = gmdate($isRaw ? 'Y-m-d\TH:i:s\Z' : 'Y-m-d\TH:00:00\Z', $time);
				if ($isRaw)
					$rows[$name] = ['connected_at' => $name, 'refresh' => $refresh];
				else
					$rows[$name] = ['period' => $name, 'connects' => ($rows[$name]['connects'] ?? 0) + 1, 'covered_s' => ($rows[$name]['covered_s'] ?? 0) + $refresh];
			}
			$query['order'] === 'asc' ? ksort($rows) : krsort($rows);

			return Create::promiseFor($this->page(array_slice(array_values($rows), (int) ($query['offset'] ?? 0), (int) $query['limit']), count($rows)));
		};

		return new AnalyticsReportSource(new AnalyticsClient(new Client(['handler' => HandlerStack::create($answer)]), 'https://analytics.example.com', 'key'));
	}

	/**
	 * @return array<int,int>
	 */
	private function connects(string $from, string $until, int $refresh): array
	{
		return array_fill_keys(range((int) strtotime($from), (int) strtotime($until), $refresh), $refresh);
	}

	/**
	 * @return array<string,array{int}>
	 */
	public static function refreshes(): array
	{
		return ['a minute' => [60], 'five minutes' => [300], 'a quarter of an hour' => [900], 'two hours' => [7200]];
	}

	#[DataProvider('refreshes')]
	public function testTheGapsHaveTheirExactTimes(int $refresh): void
	{
		$connects = $this->connects('2026-11-30T00:00:00Z', '2026-12-01T12:00:00Z', $refresh) + $this->connects('2026-12-02T06:00:00Z', '2026-12-02T22:00:00Z', $refresh);

		$gaps = $this->sourceOf($connects)->findConnectGaps(self::UUID, $this->period);

		static::assertNotNull($gaps);
		static::assertSame([['from' => strtotime('2026-12-01T12:00:00Z'), 'until' => strtotime('2026-12-02T06:00:00Z')]], $gaps['gaps']);
		static::assertSame([strtotime('2026-12-02T22:00:00Z'), $refresh], [$gaps['last'], $gaps['last_refresh']]);
		static::assertLessThan(strtotime('2026-12-01T00:00:00+01:00'), $gaps['first']);
	}

	public function testAShortGapAtTheFullHourIsFoundAndTheCompleteHoursAreNotRead(): void
	{
		$connects = $this->connects('2026-11-30T00:00:00Z', '2026-12-01T11:57:00Z', 60) + $this->connects('2026-12-01T12:03:00Z', '2026-12-02T22:59:00Z', 60);

		$gaps = $this->sourceOf($connects)->findConnectGaps(self::UUID, $this->period);

		static::assertSame([['from' => strtotime('2026-12-01T11:57:00Z'), 'until' => strtotime('2026-12-01T12:03:00Z')]], $gaps['gaps'] ?? null);
		// the sums, the first hours, the ones around the gap and the last ones
		static::assertTrue(isset($this->history[3]) && !isset($this->history[4]));
	}

	public function testALongTimeWithoutThePlayerStartsWithItsLastConnect(): void
	{
		$last = (int) strtotime('2026-11-02T10:20:00Z');

		static::assertSame(['first' => $last - 60, 'last' => $last, 'last_refresh' => 60, 'gaps' => []], $this->sourceOf([$last - 60 => 60, $last => 60])->findConnectGaps(self::UUID, $this->period));
		static::assertNull($this->sourceOf([])->findConnectGaps(self::UUID, $this->period));
	}

	/**
	 * @return list<string> the paths of all requests
	 */
	private function paths(): array
	{
		$paths = [];
		for ($number = 0; isset($this->history[$number]); $number++)
			$paths[] = $this->sent($number)->getUri()->getPath();

		return $paths;
	}

	/**
	 * A newer garlic-analytics can have more fields, an older one less: the pages get the ones they know.
	 */
	public function testTheRowsHaveOnlyTheKnownFields(): void
	{
		$source = $this->source(
			$this->page([['new' => 1, 'plays' => 5, 'content_id' => 'abc']]),
			$this->page([['new' => 1, 'plays' => 5, 'content_id' => 'abc']]),
			$this->page([['new' => 1, 'plays' => 5, 'player_id' => self::UUID]]),
			$this->page([['new' => 1, 'start_time' => '2026-12-01T10:00:00Z', 'content_id' => 'abc']]),
			$this->page([['new' => 1, 'event_type' => 'error', 'event_time' => '2026-12-01T10:00:00Z', 'metadata' => ['code' => 7]]])
		);
		$filter = ContentFilter::ofPlaylists([2]);

		static::assertSame([['content_id' => 'abc', 'plays' => 5, 'duration_s' => 0]], $source->findPlays(self::UUID, $this->period));
		static::assertSame([['content_id' => 'abc', 'plays' => 5, 'duration_s' => 0]], $source->findGroupPlays([self::UUID], $filter, $this->period));
		static::assertSame([['player_id' => self::UUID, 'plays' => 5, 'duration_s' => 0]], $source->findGroupPlaysPerPlayer([self::UUID], $filter, $this->period));
		static::assertSame([['content_id' => 'abc', 'start_time' => '2026-12-01T10:00:00Z', 'end_time' => '', 'duration_s' => 0]], $source->findPlayLog(self::UUID, $this->period, 100, 0)['items']);
		static::assertSame([['event_time' => '2026-12-01T10:00:00Z', 'event_type' => 'error', 'event_source' => '', 'event_name' => '', 'metadata' => ['code' => '7']]], $source->findEvents(self::UUID, $this->period, '', 100, 0)['items']);
	}

	/**
	 * The page shows the events from the newest, the state of the player needs the system reports from the oldest.
	 */
	public function testTheEventsStartWithTheNewestAndTheSystemReportsWithTheOldest(): void
	{
		$source = $this->source($this->page([]), $this->page([]));
		$source->findEvents(self::UUID, $this->period, '', 100, 0);
		$source->findSystemReports(self::UUID, $this->period);

		static::assertSame(['/v1/eventlog', '/v1/systemlog'], $this->paths());
		static::assertSame(['desc', 'asc'], [$this->query()['order'], $this->query(1)['order']]);
	}

	/**
	 * @param array<string,mixed> $row
	 * @return list<Response> as many pages as are read at most
	 */
	private function endlessPages(array $row): array
	{
		return array_fill(0, 10, $this->page([$row], 99999));
	}

	/**
	 * A server which always promises more rows must not keep the page busy for ever.
	 */
	public function testAtMostTenPagesAreRead(): void
	{
		static::assertCount(10, $this->source(...$this->endlessPages(['content_id' => 'abc', 'plays' => 1]))->findGroupPlays([self::UUID], ContentFilter::ofPlaylists([2]), $this->period));
		static::assertCount(10, $this->source(...$this->endlessPages(['reported_at' => '2026-12-01T10:00:00Z']))->findSystemReports(self::UUID, $this->period));
		static::assertCount(20, $this->paths());

		$time = (int) strtotime('2026-11-30T10:05:00Z');
		$gaps = $this->source(
			...$this->endlessPages(['period' => '2026-11-30T10:00:00Z', 'connects' => 1, 'covered_s' => 60]),
			...[$this->page([['connected_at' => '2026-11-30T10:05:00Z', 'refresh' => 60]])]
		)->findConnectGaps(self::UUID, $this->period);

		static::assertSame(['first' => $time, 'last' => $time, 'last_refresh' => 60, 'gaps' => []], $gaps);
		static::assertSame([...array_fill(0, 10, '/v1/connectlog'), '/v1/connectlog/raw'], array_slice($this->paths(), 20));
		static::assertSame(['0', '1000', '9000'], [$this->query(20)['offset'], $this->query(21)['offset'], $this->query(29)['offset']]);
	}

	/**
	 * Every hour misses some connects, but never long enough for a gap: all single connects have to be read. A
	 * request is for a day at most and has more than one page then.
	 */
	public function testTheSingleConnectsAreReadDayByDayAndPageByPage(): void
	{
		$connects = [];
		for ($hour = (int) strtotime('2026-11-29T23:00:00Z'); $hour < (int) strtotime('2026-12-02T23:00:00Z'); $hour += 3600)
			$connects += array_fill_keys(range($hour, $hour + 56 * 60, 60), 60);

		$gaps = $this->sourceOf($connects)->findConnectGaps(self::UUID, $this->period);

		static::assertSame(['first' => strtotime('2026-11-29T23:00:00Z'), 'last' => strtotime('2026-12-02T22:56:00Z'), 'last_refresh' => 60, 'gaps' => []], $gaps);
		static::assertSame(['/v1/connectlog', ...array_fill(0, 6, '/v1/connectlog/raw')], $this->paths());
		static::assertSame(['0', '1000', '0', '1000', '0', '1000'], array_map(fn(int $number): mixed => $this->query($number)['offset'], range(1, 6)));
		foreach ([1, 3, 5] as $day => $number)
		{
			$from = gmdate('Y-m-d\TH:i:sP', (int) strtotime('2026-11-29T23:00:00Z') + $day * 86400);
			$to   = gmdate('Y-m-d\TH:i:sP', (int) strtotime('2026-11-30T23:00:00Z') + $day * 86400);
			static::assertSame([$from, $to], [$this->query($number)['from'], $this->query($number)['to']]);
		}
	}

	/**
	 * The player comes back with the first second of the period: the gap starts with its last connect before.
	 */
	public function testAGapCanEndWithTheStartOfThePeriod(): void
	{
		$last  = (int) strtotime('2026-11-02T10:20:00Z');
		$start = (int) strtotime('2026-12-01T00:00:00+01:00');

		$gaps = $this->sourceOf([$last - 7200 => 60, $last => 60] + $this->connects('2026-11-30T23:00:00Z', '2026-12-02T22:59:00Z', 60))->findConnectGaps(self::UUID, $this->period);

		static::assertSame([['from' => $last, 'until' => $start]], $gaps['gaps'] ?? null);
		static::assertSame($last, $gaps['first'] ?? null);
		static::assertSame(['hour', 'asc'], [$this->query()['resolution'], $this->query()['order']]);
		static::assertSame(['hour', 'desc', '1'], [$this->query(1)['resolution'], $this->query(1)['order'], $this->query(1)['limit']]);
	}

	/**
	 * The hour before the gap is complete, and so are the ones before it: they say nothing about the gap.
	 */
	public function testAGapAfterACompleteHourIsFound(): void
	{
		$connects = $this->connects('2026-11-30T00:00:00Z', '2026-12-01T11:59:00Z', 60) + $this->connects('2026-12-01T12:10:00Z', '2026-12-02T22:59:00Z', 60);

		$gaps = $this->sourceOf($connects)->findConnectGaps(self::UUID, $this->period);

		static::assertSame([['from' => strtotime('2026-12-01T11:59:00Z'), 'until' => strtotime('2026-12-01T12:10:00Z')]], $gaps['gaps'] ?? null);
	}
}
