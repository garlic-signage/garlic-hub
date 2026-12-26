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

use App\Framework\Xml\XmlParsingException;
use DateTimeImmutable;
use DateTimeZone;
use Generator;
use XMLReader;

/**
 * Reads the reports of the SMIL players entry by entry, so a large log needs little memory:
 *
 *   <report><date/><player id="..."><contentPlayLog><contentPlayed> fields </contentPlayed> ...
 *
 * The namespace differs between the players, so only the names of the elements count. A broken file throws, maybe
 * after some entries: the caller drops them.
 */
class ReportParser
{
	private const array FIELDS = [
		'contentId', 'startTime', 'endTime',
		'eventType', 'eventTime', 'eventSource', 'eventName',
		'systemStartTime', 'totalCapacity', 'totalFreeSpace', 'cpuUsage', 'cpuTemperature', 'memoryTotal', 'memoryUsed', 'hdmiOutput',
		'lastUpdateTime', 'state',
		'resourceURI', 'contentLength', 'transferLength', 'lastModified'
	];

	/** the parts of a system report with properties; what is in factoryDefault is not in use */
	private const array DEVICE_SECTIONS = ['modelInfo', 'factoryDefault', 'userPref', 'hardware', 'interface'];

	private const array INTERFACE_FIELDS = ['type', 'mac', 'ip', 'netmask', 'ip_v6'];

	/**
	 * @throws XmlParsingException
	 */
	public function playerId(string $path): string
	{
		foreach ($this->elements($path) as $reader)
		{
			if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'player')
				return trim((string) $reader->getAttribute('id'));
		}

		throw new XmlParsingException('The report has no player.');
	}

	/**
	 * @return Generator<int,array<string,mixed>>
	 * @throws XmlParsingException
	 */
	public function parse(ReportType $type, string $path): Generator
	{
		$playerId = '';
		$date     = '';
		$fields   = null;
		$hasLog   = false;
		foreach ($this->elements($path) as $reader)
		{
			$name = $reader->localName;
			if ($reader->nodeType === XMLReader::END_ELEMENT)
			{
				if ($fields !== null && $name === $type->itemElement())
				{
					yield $this->row($type, $playerId, $fields);
					$fields = null;
				}
				continue;
			}

			if ($name === 'player')
				$playerId = trim((string) $reader->getAttribute('id'));
			$hasLog = $hasLog || $name === $type->logElement();

			if ($hasLog && $name === $type->itemElement())
				$fields = ['id' => trim((string) $reader->getAttribute('id')), 'date' => $date];
			elseif ($fields === null)
				$date = $name === 'date' ? trim($reader->readString()) : $date;
			elseif ($name === 'timeZone' || $name === 'systemTimeZone') // older players have the first one
				$fields['timeZone'] = trim($reader->readString());
			elseif ($name === 'meta')
				$fields['meta:' . $reader->getAttribute('name')] = (string) $reader->getAttribute('content');
			elseif (in_array($name, self::FIELDS, true))
				$fields[$name] = trim($reader->readString());
		}

		if (!$hasLog)
			throw new XmlParsingException('The report has no ' . $type->logElement() . '.');
	}

	/**
	 * The properties of a system report which are not part of the history. Empty ones and secrets are left out.
	 *
	 * @return array{reported_at: string, device: array<string,string>, player: array<string,string>, settings: array<string,string>, network: list<array<string,list<string>>>}
	 * @throws XmlParsingException
	 */
	public function parseDevice(string $path): array
	{
		$date    = '';
		$section = '';
		$prefix  = '';
		$device  = $player = $settings = $network = [];
		foreach ($this->elements($path) as $reader)
		{
			$name = $reader->localName;
			if ($reader->nodeType === XMLReader::END_ELEMENT)
			{
				$section = $name === $section ? '' : $section;
				continue;
			}

			if (in_array($name, self::DEVICE_SECTIONS, true))
			{
				$id      = trim((string) $reader->getAttribute('id'));
				$section = $reader->isEmptyElement ? '' : $name;
				$prefix  = $name === 'hardware' ? $id . ' ' : '';
				if ($name === 'interface')
					$network[] = ['id' => [$id]];
			}
			elseif ($name === 'date' && $date === '')
				$date = trim($reader->readString());
			elseif ($name === 'prop')
			{
				$property = trim((string) $reader->getAttribute('name'));
				$value    = trim((string) $reader->getAttribute('value'));
				if ($value === '' || preg_match('/passw|secret|token|psk|key$/i', $property) === 1)
					continue;

				if ($section === 'modelInfo' || $section === 'hardware')
					$device[$prefix . $property] = $value;
				elseif ($section === 'userPref' && str_starts_with($property, 'garlic.'))
					$player[$property] = $value;
				elseif ($section === 'userPref')
					$settings[$property] = $value;
			}
			elseif ($section === 'interface' && $network !== [] && in_array($name, self::INTERFACE_FIELDS, true))
			{
				$value = trim($reader->readString());
				if ($value !== '')
					$network[count($network) - 1][$name][] = $value;
			}
		}

		return ['reported_at' => $this->time($date), 'device' => $device, 'player' => $player, 'settings' => $settings, 'network' => $network];
	}

	/**
	 * @return Generator<int,XMLReader>
	 * @throws XmlParsingException
	 */
	private function elements(string $path): Generator
	{
		$previous = libxml_use_internal_errors(true);
		libxml_clear_errors();
		$reader = XMLReader::open($path, null, LIBXML_NONET);
		try
		{
			if (!$reader instanceof XMLReader)
				throw new XmlParsingException('The report can not be opened.');

			while ($reader->read())
			{
				// no player sends one, and it could define entities
				if ($reader->nodeType === XMLReader::DOC_TYPE)
					throw new XmlParsingException('The report has a document type.');

				if ($reader->nodeType === XMLReader::ELEMENT || $reader->nodeType === XMLReader::END_ELEMENT)
					yield $reader;
			}

			$errors = libxml_get_errors();
			if ($errors !== [])
				throw new XmlParsingException('The report is no valid XML: ' . trim($errors[0]->message) . ' in line ' . $errors[0]->line, $errors);
		}
		finally
		{
			if ($reader instanceof XMLReader)
				$reader->close();
			libxml_clear_errors();
			libxml_use_internal_errors($previous);
		}
	}

	/**
	 * @param array<string,string> $fields
	 * @return array<string,mixed>
	 * @throws XmlParsingException
	 */
	private function row(ReportType $type, string $playerId, array $fields): array
	{
		return match ($type)
		{
			ReportType::PLAYLOG => [
				'player_id'  => $playerId,
				'content_id' => $this->text($fields, 'contentId'),
				'start_time' => $this->time($this->text($fields, 'startTime')),
				'end_time'   => $this->time($this->text($fields, 'endTime'))
			],
			ReportType::EVENT => [
				'player_id'    => $playerId,
				'event_time'   => $this->time($this->text($fields, 'eventTime')),
				'event_type'   => strtolower($this->text($fields, 'eventType')),
				'event_source' => $this->text($fields, 'eventSource'),
				'event_name'   => $this->text($fields, 'eventName'),
				'metadata'     => (object) $this->metadata($fields)
			],
			ReportType::SYSTEM => [
				'player_id'       => $playerId,
				'reported_at'     => $this->time($this->text($fields, 'date')),
				'system_start'    => $this->time($this->text($fields, 'systemStartTime')),
				'time_zone'       => $this->text($fields, 'timeZone'),
				'disk_total'      => $this->number($fields, 'totalCapacity') ?? 0,
				'disk_free'       => $this->number($fields, 'totalFreeSpace') ?? 0,
				'cpu_usage'       => $this->number($fields, 'cpuUsage'),
				'cpu_temperature' => $this->number($fields, 'cpuTemperature'),
				'memory_total'    => $this->number($fields, 'memoryTotal'),
				'memory_used'     => $this->number($fields, 'memoryUsed'),
				'hdmi_output'     => $fields['hdmiOutput'] ?? ''
			],
			ReportType::EXECUTION => [
				'player_id'  => $playerId,
				'task_id'    => $this->text($fields, 'id'),
				'updated_at' => $this->time($this->text($fields, 'lastUpdateTime')),
				'state'      => strtolower($this->text($fields, 'state'))
			],
			ReportType::INVENTORY => [
				'resource_uri'     => $this->text($fields, 'resourceURI'),
				'state'            => strtolower($this->text($fields, 'state')),
				'file_size'        => $this->number($fields, 'contentLength') ?? 0,
				'transferred_size' => $this->number($fields, 'transferLength') ?? 0,
				'last_modified'    => ($fields['lastModified'] ?? '') === '' ? null : $this->time($fields['lastModified'])
			],
			ReportType::PLAYLOG_HOURLY, ReportType::CONNECT => []
		};
	}

	/**
	 * @param array<string,string> $fields
	 * @return array<string,string>
	 */
	private function metadata(array $fields): array
	{
		$metadata = [];
		foreach ($fields as $name => $value)
		{
			if (str_starts_with($name, 'meta:'))
				$metadata[substr($name, 5)] = $value;
		}

		return $metadata;
	}

	/**
	 * @param array<string,string> $fields
	 * @throws XmlParsingException
	 */
	private function text(array $fields, string $name): string
	{
		$text = $fields[$name] ?? '';
		if ($text === '')
			throw new XmlParsingException('An entry of the report has no ' . $name . '.');

		return $text;
	}

	/**
	 * Null when the player does not tell it. The load has a "%", the temperature a "°C" behind.
	 *
	 * @param array<string,string> $fields
	 */
	private function number(array $fields, string $name): ?int
	{
		return preg_match('/^-?\d{1,18}(?=\D*$)/', $fields[$name] ?? '', $matches) === 1 ? (int) $matches[0] : null;
	}

	/**
	 * @throws XmlParsingException
	 */
	private function time(string $time): string
	{
		if (preg_match('/^\d{4}-\d\d-\d\d[T ]\d\d:\d\d:\d\d(\.\d+)?(Z|[+-]\d\d:?\d\d)?$/D', $time) !== 1 || strtotime($time) === false)
			throw new XmlParsingException('An entry of the report has no valid time: ' . $time);

		$utc = new DateTimeZone('UTC');

		return new DateTimeImmutable($time, $utc)->setTimezone($utc)->format('Y-m-d H:i:s');
	}
}
