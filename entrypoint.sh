#!/bin/bash


# create .env secret only when not exists

umask 002
chown -R www-data:www-data /var/www/public/var /var/www/var
chmod -R 775 /var/www/public/var /var/www/var

# move mediapool/templates from public/var to var/storage (must run before mkdir below)
/var/www/bin/migrate-storage.sh /var/www || exit 1

# Anything still in public/var after the migration was not moved (target already existed, or
# the data is of a kind this version does not know). It is no longer served or read, so say so loudly.
# Only the files of the design belong there (public/var/branding).
if [ -d /var/www/public/var ] && [ -n "$(find /var/www/public/var -mindepth 1 -not -path "/var/www/public/var/branding*" -print -quit 2>/dev/null)" ]; then
    echo "WARNING: /var/www/public/var still contains data that was NOT migrated to /var/www/var:" >&2
    find /var/www/public/var -mindepth 1 -maxdepth 2 -not -path "/var/www/public/var/branding*" >&2
    echo "WARNING: garlic-hub no longer reads these files from public/var. Move the files by hand or they stay unreachable." >&2
fi

mkdir -p \
  /var/www/var \
  /var/www/var/cache \
  /var/www/var/logs \
  /var/www/var/weblogs \
  /var/www/var/devicelogs \
  /var/www/var/keys \
  /var/www/var/settings \
  /var/www/var/sessions \
  /var/www/var/storage/mediapool/thumbs \
  /var/www/var/storage/mediapool/originals \
  /var/www/var/storage/templates/thumbs \
  /var/www/var/storage/templates/originals \
  /var/www/var/storage/playlists/items/thumbs \
  /var/www/var/storage/playlists/items/originals

# media.php signs its delivery urls with it and the images of the template items are named with it. The .env is part
# of the image, so the secret is kept in the volume: a new container must find the images of the old one.
# An empty value (as in .env.dist) counts as missing.
SECRET_PATTERN='^APP_SECRET=[[:space:]]*[^[:space:]#]'
SECRET_FILE=/var/www/var/keys/app_secret
if ! grep -qE "$SECRET_PATTERN" /var/www/.env; then
    if ! grep -qsE "$SECRET_PATTERN" "$SECRET_FILE"; then
        echo "Create random APP_SECRET..."
        echo "APP_SECRET=$(openssl rand -hex 16)" > "$SECRET_FILE"
    fi
    sed -i '/^APP_SECRET=/d' /var/www/.env
    cat "$SECRET_FILE" >> /var/www/.env
elif ! grep -qsE "$SECRET_PATTERN" "$SECRET_FILE"; then
    # a container from before the secret was kept in the volume, or an own .env
    grep -E "$SECRET_PATTERN" /var/www/.env > "$SECRET_FILE"
fi

# the edition edge is called core now: an older .env still names it edge
if grep -qE '^APP_PLATFORM_EDITION=[[:space:]]*edge([[:space:]#]|$)' /var/www/.env; then
    echo "Renaming the edition edge to core..."
    sed -i -E 's/^APP_PLATFORM_EDITION=[[:space:]]*edge([[:space:]#]|$)/APP_PLATFORM_EDITION=core\1/' /var/www/.env
fi

if ! grep -q '^APP_CONTAINER=' /var/www/.env; then
    echo "Setting CONTAINER environment variable..."
    echo "APP_CONTAINER=docker" >> /var/www/.env
fi

if [[ -f var/keys/private.key && -f var/keys/public.key && -f var/keys/encryption.key ]]; then
    echo "Keys already exist. Skipping generation."
else
    echo "Create crypto keys..."
    openssl genpkey -algorithm RSA -out var/keys/private.key -pkeyopt rsa_keygen_bits:2048
    openssl rsa -pubout -in var/keys/private.key -out var/keys/public.key
    php vendor/bin/generate-defuse-key > var/keys/encryption.key
    echo "Keys successfully created!"
fi

php bin/console.php db:migrate

# before Apache creates them as root: logrotate works as www-data
touch /var/www/var/weblogs/access.log /var/www/var/weblogs/error.log

chown -R www-data:www-data /var/www/public/var /var/www/var
chmod -R 775 /var/www/public/var /var/www/var

# the scheduler: every 5 minutes, it ends at once while it is not enabled on the settings page
echo '*/5 * * * * www-data cd /var/www && /usr/local/bin/php bin/console.php schedule:run >> /var/www/var/logs/scheduler.log 2>&1' > /etc/cron.d/garlic-hub
chmod 0644 /etc/cron.d/garlic-hub
cron

# Apache starten
exec apache2-foreground
