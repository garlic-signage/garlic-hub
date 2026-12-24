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

use App\Framework\Config\Config;
use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\AnalyticsClient;
use App\Modules\Player\Reports\ConnectLog;
use App\Modules\Player\Reports\ConnectLogCollector;
use App\Modules\Player\Reports\Sinks\AnalyticsConnectSink;
use DateTimeImmutable;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Psr\Log\NullLogger;
use Tests\Support\RecordingConfigLoader;

/**
 * From the request of a player over the files to the API of garlic-analytics.
 */
#[Group('units')]
class ConnectLogTest extends TestCase
{
	private string $directory;
	/** @var list<list<array<string,mixed>>> the events of every request */
	private array $sent = [];

	protected function setUp(): void
	{
		$this->directory = sys_get_temp_dir() . '/hub-connects-' . bin2hex(random_bytes(4));
	}

	protected function tearDown(): void
	{
		new Filesystem(new LocalFilesystemAdapter(dirname($this->directory)))->deleteDirectory(basename($this->directory));
	}

	private function record(string $enabled, string $scheduler, string $server, string $apiUrl): int
	{
		$config = new Config(new RecordingConfigLoader([
			'player' => ['Reports' => ['enabled' => $enabled, 'server' => $server, 'report_api_url' => $apiUrl]],
			'system' => ['Scheduler' => ['enabled' => $scheduler]]
		]));
		new ConnectLog($config, $this->directory, new NullLogger())->record('player-1', 300);

		return count(glob($this->directory . '/*.jsonl') ?: []);
	}

	/**
	 * @return array<string,array{string,string,string,string,int}>
	 */
	public static function settings(): array
	{
		return [
			'internal'             => ['1', '1', 'internal', '', 1],
			'external'             => ['1', '1', 'external', 'https://analytics.example.com', 1],
			'external without API' => ['1', '1', 'external', '', 0],
			'without scheduler'    => ['1', '0', 'internal', '', 0],
			'off'                  => ['0', '1', 'internal', '', 0],
		];
	}

	#[DataProvider('settings')]
	public function testAConnectIsOnlyNotedWhenSomebodyTakesIt(string $enabled, string $scheduler, string $server, string $apiUrl, int $expected): void
	{
		static::assertSame($expected, $this->record($enabled, $scheduler, $server, $apiUrl));
	}

	/**
	 * @param list<int> $seconds after 10:00
	 */
	private function write(string $minute, array $seconds, string $player = 'player-1'): void
	{
		if (!is_dir($this->directory))
			mkdir($this->directory);
		foreach ($seconds as $second)
			file_put_contents($this->directory . '/2026-12-24-' . $minute . '.jsonl', json_encode(['player_id' => $player, 'connected_at' => gmdate('Y-m-d\TH:i:s\Z', 1798106400 + $second), 'refresh' => 60]) . "\n", FILE_APPEND);
	}

	private function collect(string $now, Response ...$answers): void
	{
		$stack = HandlerStack::create(new MockHandler(array_values($answers)));
		$stack->push(fn(callable $next): callable => function (RequestInterface $request, array $options) use ($next): mixed
		{
			$body         = json_decode((string) $request->getBody(), true);
			$this->sent[] = is_array($body) ? $body['events'] : [];
			static::assertSame('POST /v1/connectlog', $request->getMethod() . ' ' . $request->getUri()->getPath());
			return $next($request, $options);
		});
		$client = new AnalyticsClient(new Client(['handler' => $stack]), 'https://analytics.example.com', 'key');
		new ConnectLogCollector(new AnalyticsConnectSink($client, new NullLogger()), $this->directory, new NullLogger())->collect(new DateTimeImmutable($now));
	}

	public function testHeadAndGetAreOneConnectAndTheOpenMinuteWaits(): void
	{
		$this->write('1000', [0, 1, 59]);
		$this->write('1000', [1], 'player-2');
		file_put_contents($this->directory . '/2026-12-24-1000.jsonl', '{"player_id": "pla', FILE_APPEND);
		$this->write('1001', [61, 119]);
		$this->write('1009', [540]);

		$this->collect('2026-12-24 10:10:05 UTC', new Response(201));

		static::assertSame(
			[['player-1', '10:00:00'], ['player-1', '10:00:59'], ['player-2', '10:00:01'], ['player-1', '10:01:59']],
			array_map(static fn(array $event): array => [$event['player_id'], substr((string) $event['connected_at'], 11, 8)], $this->sent[0])
		);
		static::assertSame(['2026-12-24-1009.jsonl'], array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])));
	}

	/**
	 * garlic-analytics recognizes a packet only when it is the same.
	 */
	public function testABatchWhichWasNotTakenComesAgainUnchanged(): void
	{
		$this->write('1000', [0]);
		try
		{
			$this->collect('2026-12-24 10:10:00 UTC', new Response(503));
			static::fail('The task has to fail.');
		}
		catch (CoreException) {}

		$this->write('1015', [900]);
		$this->collect('2026-12-24 10:20:00 UTC', new Response(201), new Response(201));

		static::assertCount(3, $this->sent);
		static::assertSame($this->sent[0], $this->sent[1]);
		static::assertSame([], glob($this->directory . '/*'));
	}

	public function testManyConnectsAreSeveralPacketsAndARefusedOneDoesNotStopTheOthers(): void
	{
		$this->write('1000', range(0, 5000 * 10, 10));

		$this->collect('2026-12-24 10:10:00 UTC', new Response(422), new Response(201));

		static::assertSame([5000, 1], array_map(count(...), $this->sent));
		static::assertSame([], glob($this->directory . '/*'));
	}

	public function testWhatNobodyTookForAWeekIsDeleted(): void
	{
		$this->write('1000', [0]);
		mkdir($this->directory . '/2026-12-10-100000-abcd');
		file_put_contents($this->directory . '/2026-12-10-100000-abcd/2026-12-10-0950.jsonl', '{}');

		$this->collect('2026-12-24 10:10:00 UTC', new Response(201));

		static::assertCount(1, $this->sent);
		static::assertSame([], glob($this->directory . '/*'));
	}
}
