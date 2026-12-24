# Export of a Multizone Playlist

A multizone playlist has no content of its own: its zones show other playlists. The export of a multizone playlist
therefore exports **nothing of its zones**. The players get every zone playlist exactly as it was exported last,
with its own export button.

## Why

- A zone playlist can belong to someone else. A viewer may use a shared playlist as zone, but must not put its
  current, perhaps unfinished state on the players.
- With the release switched on, an editor only reports a playlist as ready and an admin exports it. Exporting the
  zones together with the multizone playlist would release them past this step.

## What the export does

1. It checks the rights on the multizone playlist itself, like every export (edit right, release).
2. For every zone with a playlist it checks that the playlist is usable and that its SMIL files exist
   (`var/smil/playlists/<id>/items.smil`). A zone playlist which was never exported stops the export with the
   message `zone_playlist_not_exported` and its name. Nothing is stored then.
3. The metrics of the multizone playlist (duration, owner duration, file size) are the highest values of the zone
   playlists, taken from their last export.
4. The layout is written to `var/smil/playlists/<id>/layout.json`. The players get this layout, not the one of the
   database: a change of the zones is only saved and reaches them with the next export.
5. The multizone playlist is marked as released and its version is recorded. The zone playlists keep their files,
   export time and release status.

## The button in the zone editor

It is the same as in the composer of the other playlists: while the release is on, an editor asks for the release
with it and an admin exports. Unsaved changes are saved first.

## After the update from 1.3.0 or older

Up to 1.3.0 the players got the layout from the database at once. Now a multizone playlist without an exported
layout shows nothing: **export every multizone playlist once after the update.**

## For users

Who changes a zone playlist exports it (or reports it for release), the players get it without a new export of the
multizone playlist. The multizone playlist is exported when its layout changes, or for the first time after its zones.

The code is in [ExportService](../src/Modules/Playlists/Services/ExportService.php), the tests in
`tests/Integration/Modules/Playlists/Services/ExportServiceTest.php`.
