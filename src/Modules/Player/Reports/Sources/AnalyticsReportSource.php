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

namespace App\Modules\Player\Reports\Sources;

use App\Framework\Exceptions\CoreException;
use App\Modules\Player\Reports\ReportPeriod;
use DateTimeInterface;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

/**
 * The reports of an external garlic-analytics, read over its API.
 */
final readonly class AnalyticsReportSource implements ReportSource
{
	use ReportRows;

	private const int PAGE_SIZE = 1000;
	private const int MAX_PAGES = 10;

	public function __construct(private Client $client, private string $apiUrl, private string $apiKey) {}

	public function findPlays(string $uuid, ReportPeriod $period): array
	{
		$page = $this->request('/v1/playlog/stats', $uuid, $period, ['sort' => 'plays', 'order' => 'desc', 'limit' => self::MAX_CONTENTS]);

		return array_map($this->toPlays(...), $page['items']);
	}

	public function findPlaysPerPeriod(string $uuid, ReportPeriod $period): array
	{
		$page  = $this->request('/v1/playlog/stats/period', $uuid, $period, ['resolution' => $period->resolution(), 'time_zone' => $period->timeZone(), 'order' => 'asc', 'limit' => self::PAGE_SIZE]);
		$plays = [];
		foreach ($page['items'] as $row)
			$plays[$this->text($row, 'period')] = $this->number($row, 'plays') ?? 0;

		return $plays;
	}

	public function findEvents(string $uuid, ReportPeriod $period, string $minType, int $limit, int $offset): array
	{
		$page = $this->request('/v1/eventlog', $uuid, $period, ['order' => 'desc', 'limit' => $limit, 'offset' => $offset] + ($minType === '' ? [] : ['min_type' => $minType]));

		return ['total' => $page['total'], 'items' => array_map($this->toEvent(...), $page['items'])];
	}

	public function findSystemReports(string $uuid, ReportPeriod $period): array
	{
		$reports = [];
		for ($number = 0; $number < self::MAX_PAGES; $number++)
		{
			$page = $this->request('/v1/systemlog', $uuid, $period, ['order' => 'asc', 'limit' => self::PAGE_SIZE, 'offset' => $number * self::PAGE_SIZE]);
			array_push($reports, ...array_map($this->toSystemReport(...), $page['items']));
			if (count($reports) >= $page['total'] || $page['items'] === [])
				break;
		}

		return $reports;
	}

	/**
	 * @param array<string,int|string> $parameters
	 * @return array{total: int, items: list<array<string,mixed>>}
	 * @throws CoreException
	 */
	private function request(string $path, string $uuid, ReportPeriod $period, array $parameters): array
	{
		$parameters += ['player_id' => $uuid, 'from' => $period->from->format(DateTimeInterface::ATOM), 'to' => $period->to->format(DateTimeInterface::ATOM)];
		try
		{
			$response = $this->client->request('GET', $this->apiUrl . $path, [
				RequestOptions::QUERY           => $parameters,
				RequestOptions::HEADERS         => ['Authorization' => 'Bearer ' . $this->apiKey],
				RequestOptions::ALLOW_REDIRECTS => false,
				RequestOptions::HTTP_ERRORS     => false
			]);
			$body     = json_decode((string) $response->getBody(), true);
		}
		catch (GuzzleException $e)
		{
			throw new CoreException('garlic-analytics is not reachable: ' . $e->getMessage());
		}

		if ($response->getStatusCode() !== 200 || !is_array($body) || !is_array($body['items'] ?? null))
			throw new CoreException('garlic-analytics answers ' . $path . ' with the status ' . $response->getStatusCode() . '.');

		return ['total' => is_int($body['total'] ?? null) ? $body['total'] : 0, 'items' => array_values(array_filter($body['items'], is_array(...)))];
	}
}
