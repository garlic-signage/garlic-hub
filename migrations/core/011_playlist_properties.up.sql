-- the settings of the composer which no query needs, serialized like the ones of the items: fill_default, transition
ALTER TABLE playlists ADD COLUMN properties TEXT NOT NULL DEFAULT '';
