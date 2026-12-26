# Player Reports

garlic-hub can take the reports of the players itself. Switch them on in the settings of the players with the server
*internal*, and switch on the scheduler: without it the players get no address. Which reports a player sends is set in
its device management.

With the server *external* the play log, the events and the system reports go to garlic-analytics. The inventory and the
executions of the commands always go to garlic-hub, so the scheduler is needed for them, too.

## Evaluation

*Reports* in the context menu of a player has the single plays, the statistics of the plays (they read only the plays
per hour), the events, the system, the connection and the inventory. The
executions of the commands are in the device management. The pages are the same for both servers: garlic-hub asks its
own Parquet files or the API of garlic-analytics. For the latter the settings need the address of the API and a key with
the scopes `read` and `ingest`. Without the address only the inventory is shown.

The tab of the system shows below the charts what the last system report has beside the history: device, player, settings
and network. It is read from `var/reports/current`, so it is missing with the server *external*. Passwords and keys are
never shown. The device management shows the values of the same report beside the fields of the configuration.

```bash
bin/console apikey:create garlic-hub --scope=ingest --scope=read
```

The play log has only the media which are set to *loggable* in the settings of the playlist item, this is off by default.
The export of a playlist writes `logContentId` for a loggable medium: `<playlist_id>-<item_id>-<checksum>` for a file in the
mediapool, `<playlist_id>-<item_id>` for templates and external media. The playlist is the one which has the item, not the one
it is nested in. The statistics add up all ids of a file, a template counts per
playlist item and shows the current preview image of the item. Older ids, only the checksum or `item<item_id>`, are still
read. A playlist which was exported before that has to be exported again.

### Playlists

*Reports* in the context menu of a playlist (`/playlists/reports/<id>`) has the plays of all its media, those of the nested
playlists and of the zones included: the statistics for all players or one of them, and the plays per player. It is there
for everybody who may edit the playlist, and only the players this user may edit count. A play belongs to the playlist
in its `logContentId`, so a playlist which is nested in two others counts for both, and plays with an older id for none.

The tab *Player* adds up all media of the playlist: two media played twice each are four plays. It shows where the playlist
ran. A click on a player opens the statistics of this playlist for this player, with every medium on its own.

### Media

*Reports* in the context menu of a medium in the mediapool (`/mediapool/reports/<media_id>`) has the players which played it and the
playlists it was played in. It is there for everybody who may see the medium, and only the players this user may edit count.
The checksum in the `logContentId` finds the plays. So the older ids count, too (*without playlist*), all copies of a file have
the same numbers, and a new version of a file starts at zero. Templates and external media have no checksum: only the
reports of a playlist show them.

For the reports of playlists and media garlic-analytics needs a version with `POST /v1/playlog/stats/group/player` and the
parameters `content_prefixes` and `content_suffix`.

### CSV files

The button *CSV* of a tab (`GET /player/reports/<id>/csv`, `GET /playlists/reports/<id>/csv`,
`GET /mediapool/reports/<media_id>/csv`) gives all rows of the chosen period and not only the page. Plays,
events and system reports are the raw records, the other tabs their table. The separator is a semicolon, the times are in
the time zone of garlic-hub, durations are seconds and sizes bytes. A text which a spreadsheet would run as a formula or show
as a date gets an apostrophe.

DuckDB writes the rows to a temporary file, garlic-analytics sends them in one answer (`GET /v1/playlog/export`,
`/v1/eventlog/export`, `/v1/systemlog/export`, so it needs a version with these). garlic-hub adds the names of the media
while it sends the file.

## Way of a report

1. The player puts an XML file to `/device-logs` (Apache with `mod_dav`), it lands in `var/devicelogs`. Only the
   upload of `*.xml` files is allowed, nobody can read them.
2. The task `player.reports` runs every ten minutes. It moves the files to `var/reports/batches/<batch>`, reads them and
   writes one Parquet file per type. An interrupted batch is finished by the next run. After that it counts the plays per
   player, medium and hour to `playlog_hourly`. Files of the play log which are not counted yet are counted, too.
3. The task `player.reports.cleanup` merges the files of a day after midnight (UTC) and deletes the days which are too old.

Files of unknown players are deleted. A broken file is kept for a week in `var/reports/failed`, the reason is in the log.

| File                  | Goes to                                      | Kept (days)                 |
|-----------------------|----------------------------------------------|-----------------------------|
| `playlog-*.xml`       | `var/reports/playlog/<day>/*.parquet`        | `playlog_days` = 730        |
| plays per hour        | `var/reports/playlog_hourly/<day>/*.parquet` | `playlog_days` = 730        |
| `event-*.xml`         | `var/reports/event/<day>/*.parquet`          | `event_days` = 90           |
| `system-*.xml`        | `var/reports/system/<day>/*.parquet`         | `system_days` = 180         |
| `task_execution-*.xml`| `var/reports/task_execution/<day>/*.parquet` | `task_execution_days` = 180 |
| connects              | `var/reports/connect/<day>/*.parquet`        | `connect_days` = 730        |
| `inventory-*.xml`     | the table `player_inventory`                 | the last one                |

The days are in the section `[Reports]` of `config/settings/config_player.ini`. `<day>` is the day the report arrived,
an entry can be older. The last system report and the last task executions of every player stay in `var/reports/current`.

`player_inventory` is written only when the inventory of the player changed. `checksum` is the one of `mediapool_files`.

## Connection log

A connect is a request of the player for its index, the player does not have to support anything for it. garlic-hub
writes a line to a file in `var/reports/connects`, a file per minute. The task `player.connects` takes the files every ten
minutes to the server of the settings: to its own Parquet files or with `POST /v1/connectlog` to garlic-analytics. While
garlic-analytics is not reachable the files wait, for a week at most.

An outage is a time without a connect which is longer than two refreshes of the player, and longer than five minutes.
HEAD and GET within ten seconds are one connect.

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
