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

namespace App\Modules\Player\Reports\Sinks;

use App\Modules\Player\Reports\AnalyticsClient;
use Psr\Log\LoggerInterface;

/**
 * garlic-analytics drops a request it already has, so the packets of a batch must always be the same.
 */
final readonly class AnalyticsConnectSink implements ConnectSink
{
	/** the limit of the API */
	private const int PACKET_SIZE = 5000;

	public function __construct(private AnalyticsClient $client, private LoggerInterface $logger) {}

	public function take(string $batch, iterable $connects): void
	{
		$packet = [];
		foreach ($connects as $connect)
		{
			$packet[] = $connect;
			if (count($packet) === self::PACKET_SIZE)
			{
				$this->send($batch, $packet);
				$packet = [];
			}
		}
		if ($packet !== [])
			$this->send($batch, $packet);
	}

	/**
	 * @param list<array{player_id: string, connected_at: string, refresh: int}> $packet
	 */
	private function send(string $batch, array $packet): void
	{
		if (!$this->client->send('/v1/connectlog', $packet))
			$this->logger->error('garlic-analytics refuses ' . count($packet) . ' connects of ' . $batch . ', they are dropped.');
	}
}
