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
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * What the API of garlic-analytics is asked and how its answers are judged. The queries are in
 * AnalyticsReportSourceTest, the packets of the connects in ConnectLogTest.
 */
#[Group('units')]
class AnalyticsClientTest extends TestCase
{
	/** @var list<array{request: RequestInterface, options: array<mixed>}> */
	private array $sent = [];

	private function client(Response|Throwable $answer): AnalyticsClient
	{
		$stack = HandlerStack::create(new MockHandler([$answer]));
		$stack->push(fn(callable $next): callable => function (RequestInterface $request, array $options) use ($next): mixed
		{
			$this->sent[] = ['request' => $request, 'options' => $options];

			return $next($request, $options);
		});

		return new AnalyticsClient(new Client(['handler' => $stack]), 'https://analytics.example.com', 'key');
	}

	/**
	 * @param callable(): mixed $call
	 */
	private function assertFails(string $message, callable $call): void
	{
		try
		{
			$call();
			static::fail('Expected a CoreException');
		}
		catch (CoreException $e)
		{
			static::assertSame($message, $e->getMessage());
		}
	}

	/**
	 * A redirect would take the key to another server.
	 *
	 * @throws CoreException
	 */
	public function testEveryRequestHasTheKeyAndFollowsNoRedirect(): void
	{
		$page = '{"total": 0, "items": []}';
		$this->client(new Response(200, [], $page))->fetch('/v1/playlog', ['limit' => 5, 'time_zone' => 'Europe/Berlin']);
		$this->client(new Response(200, [], $page))->query('/v1/group', ['player_ids' => ['a', 'b']]);
		$this->client(new Response(201))->send('/v1/connectlog', [['player_id' => 'a']]);
		$this->client(new Response(200, ['Content-Type' => 'text/csv']))->download('/v1/export', ['order' => 'desc']);

		static::assertSame([
			['GET', 'https://analytics.example.com/v1/playlog?limit=5&time_zone=Europe%2FBerlin', ''],
			['POST', 'https://analytics.example.com/v1/group', '{"player_ids":["a","b"]}'],
			['POST', 'https://analytics.example.com/v1/connectlog', '{"events":[{"player_id":"a"}]}'],
			['GET', 'https://analytics.example.com/v1/export?order=desc', ''],
		], array_map(static fn(array $sent): array => [$sent['request']->getMethod(), (string) $sent['request']->getUri(), (string) $sent['request']->getBody()], $this->sent));
		foreach ($this->sent as $sent)
		{
			static::assertSame('Bearer key', $sent['request']->getHeaderLine('Authorization'));
			static::assertFalse($sent['options'][RequestOptions::ALLOW_REDIRECTS]);
		}
	}

	/**
	 * @throws CoreException
	 */
	public function testAPageHasOnlyRows(): void
	{
		static::assertSame(['total' => 7, 'items' => [['a' => 1], ['b' => 2]]], $this->client(new Response(200, [], '{"total": 7, "items": ["x", {"a": 1}, null, {"b": 2}]}'))->fetch('/v1/playlog', []));
		static::assertSame(['total' => 0, 'items' => []], $this->client(new Response(200, [], '{"items": []}'))->fetch('/v1/playlog', []));
		static::assertSame(['total' => 0, 'items' => []], $this->client(new Response(200, [], '{"total": "many", "items": []}'))->fetch('/v1/playlog', []));
	}

	/**
	 * @return array<string,array{int,string}> the status and the body
	 */
	public static function wrongPages(): array
	{
		return [
			'an error which looks like a page' => [500, '{"total": 1, "items": [{"a": 1}]}'],
			'another success'                  => [206, '{"total": 1, "items": [{"a": 1}]}'],
			'a wrong key'                      => [401, '{"error": "unauthorized"}'],
			'no JSON'                          => [200, '<html></html>'],
			'a number'                         => [200, '5'],
			'no items'                         => [200, '{"total": 1}'],
			'items which are no list'          => [200, '{"total": 1, "items": "a"}'],
		];
	}

	#[DataProvider('wrongPages')]
	public function testAnAnswerWhichIsNoPageIsAnError(int $status, string $body): void
	{
		$message = 'garlic-analytics answers /v1/playlog with the status ' . $status . '.';

		$this->assertFails($message, fn() => $this->client(new Response($status, [], $body))->fetch('/v1/playlog', []));
		$this->assertFails($message, fn() => $this->client(new Response($status, [], $body))->query('/v1/playlog', []));
	}

	/**
	 * garlic-analytics needs some minutes for a large export.
	 *
	 * @throws CoreException
	 */
	public function testADownloadIsAFileWhichIsReadFromTheStart(): void
	{
		$file = $this->client(new Response(200, ['Content-Type' => 'text/csv; charset=utf-8'], "a,b\n1,2\n"))->download('/v1/export', []);

		static::assertSame("a,b\n1,2\n", stream_get_contents($file));
		static::assertSame(320, $this->sent[0]['options'][RequestOptions::TIMEOUT] ?? null);
	}

	/**
	 * @return array<string,array{int,string}> the status and the type
	 */
	public static function wrongDownloads(): array
	{
		return ['an error' => [500, 'text/csv'], 'another type' => [200, 'application/json'], 'no type' => [200, '']];
	}

	#[DataProvider('wrongDownloads')]
	public function testAnAnswerWhichIsNoCsvIsAnError(int $status, string $type): void
	{
		$this->assertFails(
			'garlic-analytics answers /v1/export with the status ' . $status . '.',
			fn() => $this->client(new Response($status, ['Content-Type' => $type], 'a'))->download('/v1/export', [])
		);
	}

	/**
	 * @return array<string,array{int,bool}> the status and whether the events were taken
	 */
	public static function finalAnswers(): array
	{
		return ['taken' => [201, true], 'bad request' => [400, false], 'too large' => [413, false], 'wrong type' => [415, false], 'not valid' => [422, false]];
	}

	/**
	 * Events which are refused for good are not sent again, otherwise they would block the next ones.
	 *
	 * @throws CoreException
	 */
	#[DataProvider('finalAnswers')]
	public function testTheEventsAreTakenOrRefusedForGood(int $status, bool $isTaken): void
	{
		static::assertSame($isTaken, $this->client(new Response($status))->send('/v1/connectlog', []));
	}

	/**
	 * @return array<string,array{int}>
	 */
	public static function temporaryAnswers(): array
	{
		return ['no new entry' => [200], 'a redirect' => [302], 'a wrong key' => [401], 'not found' => [404], 'too many requests' => [429], 'overloaded' => [503]];
	}

	/**
	 * These can be repaired: the events must not get lost.
	 */
	#[DataProvider('temporaryAnswers')]
	public function testTheEventsHaveToBeSentAgain(int $status): void
	{
		$this->assertFails('garlic-analytics answers /v1/connectlog with the status ' . $status . '.', fn() => $this->client(new Response($status))->send('/v1/connectlog', []));
	}

	public function testAServerWhichIsNotReachableIsAnErrorWithTheReason(): void
	{
		$client = $this->client(new ConnectException('Connection refused', new Request('GET', '/')));

		$this->assertFails('garlic-analytics is not reachable: Connection refused', static fn() => $client->send('/v1/connectlog', []));
	}
}
