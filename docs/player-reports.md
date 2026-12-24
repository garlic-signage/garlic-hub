# Player Reports

garlic-hub can take the reports of the players itself. Switch them on in the settings of the players with the server
*internal*, and switch on the scheduler: without it the players get no address. Which reports a player sends is set in
its remote maintenance.

## Way of a report

1. The player puts an XML file to `/device-logs` (Apache with `mod_dav`), it lands in `var/devicelogs`. Only the
   upload of `*.xml` files is allowed, nobody can read them.
2. The task `player.reports` runs every ten minutes. It moves the files to `var/reports/batches/<batch>`, reads them and
   writes one Parquet file per type. An interrupted batch is finished by the next run.
3. The task `player.reports.cleanup` merges the files of a day after midnight (UTC) and deletes the days which are too old.

Files of unknown players are deleted. A broken file is kept for a week in `var/reports/failed`, the reason is in the log.

| File                  | Goes to                                      | Kept (days)                 |
|-----------------------|----------------------------------------------|-----------------------------|
| `playlog-*.xml`       | `var/reports/playlog/<day>/*.parquet`        | `playlog_days` = 730        |
| `event-*.xml`         | `var/reports/event/<day>/*.parquet`          | `event_days` = 90           |
| `system-*.xml`        | `var/reports/system/<day>/*.parquet`         | `system_days` = 180         |
| `task_execution-*.xml`| `var/reports/task_execution/<day>/*.parquet` | `task_execution_days` = 180 |
| `inventory-*.xml`     | the table `player_inventory`                 | the last one                |

The days are in the section `[Reports]` of `config/settings/config_player.ini`. `<day>` is the day the report arrived,
an entry can be older. The last system report and the last task executions of every player stay in `var/reports/current`.

`player_inventory` is written only when the inventory of the player changed. `checksum` is the one of `mediapool_files`.

## Parquet and DuckDB

A Parquet file never changes after it got its name, so nobody waits for a lock and a copy needs only the new files. The
columns are in `ReportType`, those of the play log, the events and the system are the ones of garlic-analytics. All times
are UTC.

The files are written with the command line program of DuckDB, `/usr/local/bin/duckdb` (`duckdb` in the section
`[Reports]`). The Docker image, ddev and the Raspberry Pi image have it, any other server gets it with:

```bash
sudo bash bin/install-duckdb.sh
```

A query by hand:

```bash
duckdb -c "SELECT content_id, count(*) FROM 'var/reports/playlog/*/*.parquet' GROUP BY content_id"
```
