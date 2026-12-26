-- the address of a player as columns of its own: the player list filters by them.
-- location_data keeps the description of the place ("behind the cash desk")
ALTER TABLE player ADD COLUMN location_name TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN location_street TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN location_country TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN location_zip TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN location_city TEXT NOT NULL DEFAULT '';

-- how to reach the owner (UID) of this player
ALTER TABLE player ADD COLUMN owner_company TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN owner_name TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN owner_phone TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN owner_fax TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN owner_mobile TEXT NOT NULL DEFAULT '';
ALTER TABLE player ADD COLUMN owner_email TEXT NOT NULL DEFAULT '';

-- which player has which file: the last inventory report of every player.
-- checksum is the one of mediapool_files, empty for a file which is not from the mediapool
CREATE TABLE player_inventory (
    player_id INTEGER NOT NULL,
    resource_uri TEXT NOT NULL,
    checksum TEXT NOT NULL DEFAULT '',
    state TEXT NOT NULL,
    file_size INTEGER NOT NULL DEFAULT 0,
    transferred_size INTEGER NOT NULL DEFAULT 0,
    last_modified DATETIME DEFAULT NULL,
    PRIMARY KEY (player_id, resource_uri),
    FOREIGN KEY (player_id) REFERENCES player(player_id) ON DELETE CASCADE
);
CREATE INDEX idx_player_inventory_checksum ON player_inventory (checksum);
