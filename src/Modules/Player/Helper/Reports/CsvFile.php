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

namespace App\Modules\Player\Helper\Reports;

use Generator;
use GuzzleHttp\Psr7\PumpStream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * A CSV file which is written while it is sent, so its size does not matter for the memory. The separator and the
 * byte order mark are the ones a spreadsheet opens without questions.
 */
final readonly class CsvFile
{
	private const string BYTE_ORDER_MARK = "\xEF\xBB\xBF";
	private const int ROWS_PER_CHUNK     = 200;

	/**
	 * @param iterable<list<int|string|null>> $rows
	 */
	public static function send(ResponseInterface $response, iterable $rows, string ...$nameParts): ResponseInterface
	{
		$names = [];
		foreach ($nameParts as $part)
			$names[] = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '-', $part), '-');

		return $response->withBody(self::stream($rows))
			->withHeader('Content-Type', 'text/csv; charset=utf-8')
			->withHeader('Content-Disposition', 'attachment; filename="' . implode('-', array_filter($names)) . '.csv"')
			->withHeader('Cache-Control', 'no-store');
	}

	/**
	 * @param iterable<list<int|string|null>> $rows
	 */
	private static function stream(iterable $rows): StreamInterface
	{
		$chunks = self::chunks($rows);

		return new PumpStream(static function () use ($chunks): string|false
		{
			if (!$chunks->valid())
				return false;

			$chunk = $chunks->current();
			$chunks->next();

			return $chunk;
		});
	}

	/**
	 * @param iterable<list<int|string|null>> $rows
	 * @return Generator<int,string>
	 */
	private static function chunks(iterable $rows): Generator
	{
		$chunk = self::BYTE_ORDER_MARK;
		$count = 0;
		foreach ($rows as $row)
		{
			$chunk .= implode(';', array_map(self::cell(...), $row)) . "\r\n";
			if (++$count % self::ROWS_PER_CHUNK === 0)
			{
				yield $chunk;
				$chunk = '';
			}
		}
		if ($chunk !== '')
			yield $chunk;
	}

	/**
	 * The texts come from players: one which a spreadsheet would run as a formula, or show as a date like the content
	 * id 2-17, gets an apostrophe.
	 */
	private static function cell(int|string|null $value): string
	{
		if (!is_string($value))
			return (string) $value;
		if (preg_match('/^(?:[=+\-@\t\r]|\d+-\d+$)/D', $value) === 1)
			$value = "'" . $value;

		return strpbrk($value, ";\"\r\n") === false ? $value : '"' . str_replace('"', '""', $value) . '"';
	}
}
