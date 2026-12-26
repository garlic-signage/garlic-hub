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

namespace Tests\Browser\Modules\Player;

use Facebook\WebDriver\WebDriverBy;
use PHPUnit\Framework\Attributes\Group;
use Tests\Browser\Support\BrowserTestCase;

/**
 * The charts of the reports are drawn. The files are the ones ReportStore writes.
 */
#[Group('browser')]
class ReportsTest extends BrowserTestCase
{
	private const string DUCKDB = '/usr/local/bin/duckdb';
	private const string UUID   = '3f0cd56c-d511-486a-a8e1-9d2cefd78b3f';
	private const string AGENT  = 'ADAPI/1.0 (UUID:' . self::UUID . '; NAME:Eingang) SK8855-ADAPI/2.0.5 (MODEL:XMP-2200)';

	private function write(string $type, string $select): void
	{
		$directory = $this->deployment()->directory() . '/var/reports/' . $type . '/' . gmdate('Y-m-d');
		if (!is_dir($directory))
			mkdir($directory, 0777, true);
		if (!is_dir($this->deployment()->directory() . '/var/reports/tmp'))
			mkdir($this->deployment()->directory() . '/var/reports/tmp', 0777, true);

		exec(self::DUCKDB . ' -init /dev/null -c ' . escapeshellarg('COPY (' . $select . ") TO '" . $directory . "/a.parquet' (FORMAT parquet)"), result_code: $code);
		static::assertSame(0, $code);
	}

	public function testTheChartsAreDrawn(): void
	{
		if (!is_executable(self::DUCKDB))
			static::markTestSkipped('DuckDB is needed.');

		$this->loadFixture('acl/users.sql');
		$this->deployment()->changeSettings('player', ['Reports' => ['enabled' => '1', 'server' => 'internal']]);
		$this->browser()->request('GET', '/smil-index?owner_id=2', ['headers' => ['User-Agent' => self::AGENT]]);
		$now = "(now() AT TIME ZONE 'UTC')::TIMESTAMP";
		$this->write('playlog', "SELECT '" . self::UUID . "' AS player_id, 'item' || (1 + floor(sqrt(i % 121)))::INT AS content_id, " . $now . " - to_hours(i) AS start_time, " . $now . " - to_hours(i) + INTERVAL 15 SECOND AS end_time FROM range(600) t(i)");
		$this->write('playlog_hourly', "SELECT '" . self::UUID . "' AS player_id, 'item' || (1 + floor(sqrt(i % 121)))::INT AS content_id, date_trunc('hour', " . $now . " - to_hours(i))::TIMESTAMP AS hour, 1::BIGINT AS plays, 15::BIGINT AS duration_s FROM range(500) t(i)");
		$this->write('system', "SELECT '" . self::UUID . "' AS player_id, " . $now . " - to_hours(i) AS reported_at, " . $now . " - INTERVAL 30 DAY AS system_start, 'Europe/Berlin' AS time_zone, 16000000000::UBIGINT AS disk_total, (9000000000 + i * 5000000)::UBIGINT AS disk_free, (30 + 15 * sin(i / 9))::INT AS cpu_usage, (52 + 6 * sin(i / 12))::INT AS cpu_temperature, 2000000000::UBIGINT AS memory_total, (900000000 + 100000000 * cos(i / 20))::UBIGINT AS memory_used, 'on' AS hdmi_output FROM range(600) t(i)");
		$this->write('connect', "SELECT '" . self::UUID . "' AS player_id, " . $now . " - to_minutes(5 * i) AS connected_at, 300::UINTEGER AS refresh FROM range(6000) t(i) WHERE i NOT BETWEEN 700 AND 760 AND i NOT BETWEEN 2000 AND 2400");
		$page = '/player/reports/' . $this->connection->fetchOne('SELECT player_id FROM player');

		$this->login('admin');
		$this->visit($page);
		$this->waitForVisible('.report-table .time');
		foreach (['statistics' => 2, 'system' => 2, 'connection' => 1] as $tab => $charts)
		{
			$this->visit($page . '?tab=' . $tab);
			$this->waitForVisible('canvas[data-chart]');
			$drawn = $this->client()->executeScript('return [...document.querySelectorAll("canvas[data-chart]")].filter((canvas) => Chart.getChart(canvas) !== undefined).length');
			static::assertSame($charts, $drawn);
		}
		$this->assertNoErrors();

		$lines = $this->client()->executeAsyncScript('const done = arguments[0]; fetch(document.querySelector(".report-filter button[formaction]").formAction + "?tab=played").then((answer) => answer.text()).then((text) => done(text.trim().split("\\r\\n").length));');
		static::assertSame(601, $lines, 'The titles and all 600 plays.');
	}

	public function testTheReportsOfAPlaylist(): void
	{
		if (!is_executable(self::DUCKDB))
			static::markTestSkipped('DuckDB is needed.');

		$this->loadFixture('acl/users.sql');
		$this->loadFixture('acl/players.sql');
		$this->loadFixture('playlists/playlists.sql');
		$this->connection->executeStatement("UPDATE player SET location_name = 'Filiale ' || player_id, location_city = 'Berlin' WHERE player_id < 4");
		$this->deployment()->changeSettings('player', ['Reports' => ['enabled' => '1', 'server' => 'internal']]);
		$this->write('playlog_hourly', "SELECT p.uuid AS player_id, '1-' || (1 + floor(sqrt(i % 40)))::INT AS content_id, date_trunc('hour', (now() AT TIME ZONE 'UTC')::TIMESTAMP - to_hours(i * p.step))::TIMESTAMP AS hour, 2::BIGINT AS plays, 30::BIGINT AS duration_s FROM range(100) t(i), (VALUES ('11111111-1111-4111-8111-111111111111', 1), ('33333333-3333-4333-8333-333333333333', 2)) p(uuid, step)");

		$this->login('admin');
		$this->visit('/playlists');
		$this->click('.playlist-contextmenu[data-action-id="1"]');
		$this->click('.context-menu .reports a');
		$this->waitForVisible('canvas[data-chart]');
		static::assertSame(2, $this->client()->executeScript('return [...document.querySelectorAll("canvas[data-chart]")].filter((canvas) => Chart.getChart(canvas) !== undefined).length'));
		$this->visit('/playlists/reports/1?tab=players');
		static::assertStringContainsString('Filiale 3, Berlin', $this->text('.report-table'));
		$this->click('.report-table a');
		$this->waitForVisible('canvas[data-chart]');
		static::assertSame('1', $this->client()->executeScript('return document.querySelector("select[name=player_id]").value'));
		$this->assertNoErrors();
	}

	public function testTheReportsOfAMedium(): void
	{
		if (!is_executable(self::DUCKDB))
			static::markTestSkipped('DuckDB is needed.');

		foreach (['acl/users.sql', 'acl/players.sql', 'playlists/playlists.sql', 'mediapool/nodes.sql', 'mediapool/files.sql'] as $fixture)
			$this->loadFixture($fixture);
		$this->connection->executeStatement("UPDATE player SET location_name = 'Filiale ' || player_id, location_city = 'Berlin' WHERE player_id < 4");
		$this->deployment()->changeSettings('player', ['Reports' => ['enabled' => '1', 'server' => 'internal']]);
		$this->write('playlog_hourly', "SELECT p.uuid AS player_id, ['1-1-', '2-7-', ''][1 + i % 3] || repeat('a', 32) AS content_id, date_trunc('hour', (now() AT TIME ZONE 'UTC')::TIMESTAMP - to_hours(i * p.step))::TIMESTAMP AS hour, 2::BIGINT AS plays, 30::BIGINT AS duration_s FROM range(100) t(i), (VALUES ('11111111-1111-4111-8111-111111111111', 1), ('33333333-3333-4333-8333-333333333333', 2)) p(uuid, step)");

		$this->login('anna');
		$this->visit('/mediapool');
		$driver = $this->client()->getWebDriver();
		$folder = static fn(string $name): string => "//span[contains(@class, 'wb-title') and text()='" . $name . "']";
		$this->client()->waitFor($folder('anna'), 10);
		$driver->findElement(WebDriverBy::xpath($folder('anna') . "/preceding-sibling::i[contains(@class, 'wb-expander')]"))->click();
		$this->client()->waitFor($folder('Fotos'), 10);
		$driver->findElement(WebDriverBy::xpath($folder('Fotos')))->click();
		$medium = '.media-item[data-media-id="11111111-1111-4111-8111-111111111111"]';
		$this->waitForVisible($medium);
		$this->actions()->contextClick($driver->findElement(WebDriverBy::cssSelector($medium)))->perform();
		$this->waitForVisible('#mediaReports');
		$this->click('#mediaReports a');
		$this->waitForVisible('canvas[data-chart]');
		static::assertSame(1, $this->client()->executeScript('return [...document.querySelectorAll("canvas[data-chart]")].filter((canvas) => Chart.getChart(canvas) !== undefined).length'));
		static::assertStringContainsString('Filiale 1, Berlin', $this->text('.report-table'));
		$this->visit('/mediapool/reports/11111111-1111-4111-8111-111111111111?tab=playlists');
		static::assertStringContainsString('Annas Lobby', $this->text('.report-table'));
	}
}
