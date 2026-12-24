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

use App\Framework\Xml\XmlParsingException;
use App\Modules\Player\Reports\ReportParser;
use App\Modules\Player\Reports\ReportType;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('units')]
class ReportParserTest extends TestCase
{
	private string $file;

	protected function setUp(): void
	{
		$this->file = (string) tempnam(sys_get_temp_dir(), 'report');
	}

	protected function tearDown(): void
	{
		unlink($this->file);
	}

	/**
	 * @return list<array<string,mixed>>
	 * @throws XmlParsingException
	 */
	private function parse(ReportType $type, string $content): array
	{
		file_put_contents($this->file, '<?xml version="1.0"?><report xmlns="http://example.com/reports"><date>2026-12-24T10:00:00Z</date><player id="uuid-1">' . $content . '</player></report>');

		return iterator_to_array(new ReportParser()->parse($type, $this->file), false);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testPlaylogTimesAreConvertedToUtc(): void
	{
		$rows = $this->parse(ReportType::PLAYLOG, '<contentPlayLog><contentPlayed><contentId>42</contentId><startTime>2026-12-24T00:30:00+0200</startTime><endTime>2026-12-24T00:30:10+02:00</endTime></contentPlayed></contentPlayLog>');

		static::assertSame([['player_id' => 'uuid-1', 'content_id' => '42', 'start_time' => '2026-12-23 22:30:00', 'end_time' => '2026-12-23 22:30:10']], $rows);
		static::assertSame('uuid-1', new ReportParser()->playerId($this->file));
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testEventWithMetadata(): void
	{
		$rows = $this->parse(ReportType::EVENT, '<playerEventLog><event><eventType>ERROR</eventType><eventTime>2026-12-24T09:00:00Z</eventTime><eventSource>downloader</eventSource><eventName>failed</eventName><metadata><meta name="url" content="a &amp; b"/></metadata></event></playerEventLog>');

		static::assertCount(1, $rows);
		static::assertSame('error', $rows[0]['event_type']);
		static::assertEquals((object) ['url' => 'a & b'], $rows[0]['metadata']);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testSystemReportWithTheTimeZoneOfOlderPlayers(): void
	{
		$rows = $this->parse(ReportType::SYSTEM, '<systemInfo><systemStartTime>2026-12-24T08:00:00Z</systemStartTime><timeZone>Europe/Berlin</timeZone><totalCapacity>1000</totalCapacity><totalFreeSpace>400</totalFreeSpace><cpuUsage>31%</cpuUsage><cpuTemperature>52°C</cpuTemperature><memoryTotal>2000</memoryTotal></systemInfo>');

		static::assertSame([[
			'player_id' => 'uuid-1', 'reported_at' => '2026-12-24 10:00:00', 'system_start' => '2026-12-24 08:00:00', 'time_zone' => 'Europe/Berlin',
			'disk_total' => 1000, 'disk_free' => 400, 'cpu_usage' => 31, 'cpu_temperature' => 52,
			'memory_total' => 2000, 'memory_used' => null, 'hdmi_output' => ''
		]], $rows);
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testInventory(): void
	{
		$rows = $this->parse(ReportType::INVENTORY, '<contentDirectory><objectInfo><object id="1"><resourceURI>http://hub/a.jpg</resourceURI><state>TRANSFER</state><contentLength>100</contentLength><transferLength>30</transferLength></object></objectInfo></contentDirectory>');

		static::assertSame([['resource_uri' => 'http://hub/a.jpg', 'state' => 'transfer', 'file_size' => 100, 'transferred_size' => 30, 'last_modified' => null]], $rows);
	}

	#[DataProvider('provideBrokenReports')]
	public function testABrokenReportIsRefused(ReportType $type, string $content): void
	{
		$this->expectException(XmlParsingException::class);

		$this->parse($type, $content);
	}

	/**
	 * @return array<string,array{ReportType, string}>
	 */
	public static function provideBrokenReports(): array
	{
		return [
			'another report'   => [ReportType::PLAYLOG, '<playerEventLog/>'],
			'not closed'       => [ReportType::PLAYLOG, '<contentPlayLog>'],
			'a field missing'  => [ReportType::PLAYLOG, '<contentPlayLog><contentPlayed><contentId>1</contentId></contentPlayed></contentPlayLog>'],
			'no time'          => [ReportType::EXECUTION, '<taskState><task id="1"><lastUpdateTime>yesterday</lastUpdateTime><state>DONE</state></task></taskState>'],
		];
	}

	/**
	 * @throws XmlParsingException
	 */
	public function testADocumentTypeIsRefused(): void
	{
		file_put_contents($this->file, '<!DOCTYPE r [<!ENTITY e SYSTEM "file:///etc/passwd">]><report><player id="&e;"/></report>');

		$this->expectException(XmlParsingException::class);
		new ReportParser()->playerId($this->file);
	}
}
