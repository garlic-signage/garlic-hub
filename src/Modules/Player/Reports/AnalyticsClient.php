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

namespace App\Modules\Player\Reports;

use App\Framework\Exceptions\CoreException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;

/**
 * The API of garlic-analytics, see its docs/openapi.yaml.
 */
readonly class AnalyticsClient
{
	/** the request is wrong: it would be refused again. A wrong key or an overloaded server can be repaired. */
	private const array REFUSED = [400, 413, 415, 422];

	/** seconds, garlic-analytics answers when the file is complete */
	private const int DOWNLOAD_TIMEOUT = 320;

	public function __construct(private Client $client, private string $apiUrl, private string $apiKey) {}

	/**
	 * @param array<string,int|string> $parameters
	 * @return array{total: int, items: list<array<string,mixed>>} one page
	 * @throws CoreException
	 */
	public function fetch(string $path, array $parameters): array
	{
		return $this->readPage($path, $this->request('GET', $path, [RequestOptions::QUERY => $parameters]));
	}

	/**
	 * A query whose parameters are too long for an address.
	 *
	 * @param array<string,int|string|list<string>> $parameters
	 * @return array{total: int, items: list<array<string,mixed>>} one page
	 * @throws CoreException
	 */
	public function query(string $path, array $parameters): array
	{
		return $this->readPage($path, $this->request('POST', $path, [RequestOptions::JSON => $parameters]));
	}

	/**
	 * @return array{total: int, items: list<array<string,mixed>>}
	 * @throws CoreException
	 */
	private function readPage(string $path, ResponseInterface $response): array
	{
		$body = json_decode((string) $response->getBody(), true);
		if ($response->getStatusCode() !== 200 || !is_array($body) || !is_array($body['items'] ?? null))
			throw new CoreException('garlic-analytics answers ' . $path . ' with the status ' . $response->getStatusCode() . '.');

		return ['total' => is_int($body['total'] ?? null) ? $body['total'] : 0, 'items' => array_values(array_filter($body['items'], is_array(...)))];
	}

	/**
	 * The answer goes to a file: it can have more rows than fit into the memory.
	 *
	 * @param array<string,int|string> $parameters
	 * @return resource the open file, it is gone when it is closed
	 * @throws CoreException
	 */
	public function download(string $path, array $parameters)
	{
		$file = tmpfile();
		if ($file === false)
			throw new CoreException('There is no temporary file for the answer of garlic-analytics.');

		$response = $this->request('GET', $path, [RequestOptions::QUERY => $parameters, RequestOptions::SINK => $file, RequestOptions::TIMEOUT => self::DOWNLOAD_TIMEOUT]);
		$answer   = $response->getBody()->detach();
		if ($response->getStatusCode() !== 200 || !str_starts_with($response->getHeaderLine('Content-Type'), 'text/csv') || $answer === null)
			throw new CoreException('garlic-analytics answers ' . $path . ' with the status ' . $response->getStatusCode() . '.');

		rewind($answer);

		return $answer;
	}

	/**
	 * @param list<array<string,mixed>> $events
	 * @return bool false when they are refused for good
	 * @throws CoreException when they have to be sent again
	 */
	public function send(string $path, array $events): bool
	{
		$status = $this->request('POST', $path, [RequestOptions::JSON => ['events' => $events]])->getStatusCode();
		if ($status === 201)
			return true;
		if (in_array($status, self::REFUSED, true))
			return false;

		throw new CoreException('garlic-analytics answers ' . $path . ' with the status ' . $status . '.');
	}

	/**
	 * @param array<string,mixed> $options
	 * @throws CoreException
	 */
	private function request(string $method, string $path, array $options): ResponseInterface
	{
		try
		{
			return $this->client->request($method, $this->apiUrl . $path, $options + [
				RequestOptions::HEADERS         => ['Authorization' => 'Bearer ' . $this->apiKey],
				RequestOptions::ALLOW_REDIRECTS => false,
				RequestOptions::HTTP_ERRORS     => false
			]);
		}
		catch (GuzzleException $e)
		{
			throw new CoreException('garlic-analytics is not reachable: ' . $e->getMessage());
		}
	}
}
