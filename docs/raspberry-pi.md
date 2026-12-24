# Raspberry Pi Image

Every release has a ready image for the Raspberry Pi: Raspberry Pi OS Lite (64-bit) with garlic-hub installed bare
metal, CMS only. It runs Apache with PHP-FPM and SQLite, the Pi plays nothing itself.

The image is an appliance for small installations without their own IT, and the easy way to try garlic-hub. If you
have a server, a virtualisation host or a NAS, use the [Docker installation](install.md) there instead.

The image is written with the [Raspberry Pi Imager](https://www.raspberrypi.com/software/). The Imager sets the
user, the WLAN and SSH, but only for images of a content repository, not for an image chosen as a local file.
Therefore every release has the repository `garlic-hub-pi.json` beside the image. Its address stays the same and
always points to the latest release:

```
https://github.com/garlic-signage/garlic-hub/releases/latest/download/garlic-hub-pi.json
```

## Requirements

- Raspberry Pi 4 (or 400) with 1 GB or more, Raspberry Pi 5. A Raspberry Pi 3 runs it, but its 100 Mbit network is
  too slow to deliver the media to many players at once.
- Storage with 32 GB or more:
  - **for operation** an SSD: on a Raspberry Pi 5 an NVMe SSD on an M.2 HAT, on a Raspberry Pi 4 a USB SSD on a
    USB 3 port. Both boot from it with a current bootloader, no SD card needed.
  - **for testing** a microSD card, class A2. SD cards wear out with the writes of the database and the logs and are
    the most common cause of a failing Pi, do not run a Pi for your displays on one.
- Raspberry Pi Imager 2.0 or newer.
- A backup, see [Backup](#backup).

## Write the card

1. Start the Imager, open the **App Options** and set the **Content Repository** to the custom URL above.
   The Imager now lists only garlic-hub. To write another OS later, set the repository back to the default.
   From the command line it works without the setting: `rpi-imager --repo <URL>`.
2. Choose your Raspberry Pi model.
3. Choose **garlic-hub** as the operating system and the SSD (connected by a USB adapter) or the card as storage.
4. Customise the system:
   - hostname, e.g. `garlic-hub`
   - user and password: there is no default user, without one you cannot log in on the Pi
   - WLAN with name, password and country, if the Pi is not connected by cable
   - time zone and keyboard
   - SSH on, with password or public key
5. Write the image, connect the SSD or put the card into the Pi and switch it on.

## First start

The first start takes a few minutes longer: cloud-init applies the settings of the Imager, then garlic-hub
creates its secret, the crypto keys and the database. Nothing of this is in the image, so every Pi gets its own.

Then open `http://<hostname>.local`, e.g. `http://garlic-hub.local`, or the IP address of the Pi. The first request
leads to `/create-initial`, where you create the admin user.

The image serves HTTP only. For HTTPS put a reverse proxy in front of it or set up a certificate in Apache.

## Memory

On every start the Pi sets the number of PHP workers and the memory limits of PHP and ImageMagick by its memory,
so the card also works after a move to another Pi:

| Memory    | PHP workers | PHP `memory_limit` | ImageMagick memory / map |
|-----------|-------------|--------------------|--------------------------|
| 1 GB      | 6           | 256M               | 128MiB / 256MiB          |
| 2 GB      | 10          | 512M               | 256MiB / 512MiB          |
| 4 GB+     | 16          | 512M               | 512MiB / 1GiB            |

More requests than workers wait in a queue instead of filling the memory. Downloads of the players do not
occupy a PHP worker: `delivery.php` hands them to Apache with X-Sendfile. With these settings a Pi 4 with 1 GB
served 200 players and 10 users at the same time, see [Load Tests](load-tests.md).

## Updates

The operating system updates itself with `unattended-upgrades`: once a day it installs the updates of Debian
(security and point releases) and of the Raspberry Pi archive (kernel and firmware). When an update needs a
restart, e.g. a new kernel or libc, the Pi restarts at **3:00 at night** in its time zone, the one set in the Imager.
Without such an update it does not restart. The players keep playing their cached content during the restart.

Your own changes to configuration files stay when a package brings a new version of them (`--force-confold`).

The settings are in `/etc/apt/apt.conf.d/52garlic-hub-unattended-upgrades`, e.g. another time in
`Unattended-Upgrade::Automatic-Reboot-Time` or `"false"` in `Unattended-Upgrade::Automatic-Reboot` to restart by
hand. What was installed is logged in `/var/log/unattended-upgrades/`.

garlic-hub itself is not part of these updates, see [Update garlic-hub](#update-garlic-hub).

## Update garlic-hub

In the web interface: **Administration → Update**, for the module admin of system. Or by SSH:

```bash
sudo garlic-hub-update
```

The button gets no root rights: it only writes the file `shared/var/update/requested`. The systemd unit
`garlic-hub-update.path` sees it and starts `garlic-hub-update.service`, which runs the same script as root. The
page shows the progress and the result of the last run from `shared/var/update/status.json`. The script always
takes the latest release from GitHub, nothing of the page.

**Automatic updates** are off by default. Switch them on in the system settings under *Automatic updates of
garlic-hub*: every night between 1:00 and 2:00 the timer `garlic-hub-update-auto.timer` runs
`garlic-hub-update --auto`, which only continues while the switch is on. It is done before the restart of the
security updates at 3:00. The page *Update* shows the result of the last night.

The update installs the latest release, if it is newer than the running one:

1. downloads `garlic-hub.tar.gz` of the latest release and checks its sha256,
2. unpacks it beside the running release,
3. saves the database to `shared/var/backups/before-<version>.sqlite` and migrates it,
4. switches to the new release and reloads PHP,
5. keeps the latest three releases.

If a step fails, the old release keeps running. The installation is laid out for this:

| Path                                    | Content                                      |
|-----------------------------------------|----------------------------------------------|
| `/var/www/garlic-hub/releases/<version>` | the code of a release                        |
| `/var/www/garlic-hub/shared`            | the data of all releases: `var/` and `.env`  |
| `/var/www/garlic-hub/current`           | link to the running release, Apache uses it  |

Back to the previous release: let `current` point to it again, put the backup of the database back and reload PHP:

```bash
cd /var/www/garlic-hub
sudo ln -sfn releases/<old version> current
sudo -u www-data sqlite3 shared/var/garlic-hub.sqlite ".restore shared/var/backups/before-<new version>.sqlite"
sudo systemctl reload php8.4-fpm
```

The configuration of Apache, PHP and ImageMagick from the image is not changed by an update.

An image from before the player reports needs DuckDB and the upload once by hand:

```bash
cd /var/www/garlic-hub
sudo bash current/bin/install-duckdb.sh
sudo a2enmod dav dav_fs
sed -e "s#/var/www/var#$PWD/shared/var#g" -e "s#/var/www#$PWD/current#g" current/dockerapp-configs/http.conf | sudo tee /etc/apache2/sites-available/garlic-hub.conf > /dev/null
sudo systemctl restart apache2
```

## Backup

The data of garlic-hub is in `/var/www/garlic-hub/shared`. Save the database, the media in `var/storage` and the keys in `var/keys`,
without the keys the encrypted data cannot be read anymore. Let SQLite write the backup of the running database,
as the user `www-data`:

```bash
sudo -u www-data sqlite3 /var/www/garlic-hub/shared/var/garlic-hub.sqlite ".backup /var/www/garlic-hub/shared/var/garlic-hub-backup.sqlite"
```

Never open the database as another user, not even to read it: SQLite then creates its `-wal` and `-shm` files with
this owner, and garlic-hub fails with "unable to open database file" until they are removed.

## Build the image yourself

The workflow `.github/workflows/release.yml`, started by hand with the tag, builds the image and attaches it with
`garlic-hub-pi.json` to the release, together with `garlic-hub.tar.gz` for `garlic-hub-update`. By hand on an
arm64 Linux host:

```bash
sudo misc/pi-image/build.sh <git-tag> [output-dir]
```

`DOWNLOAD_URL` sets the address of the image in `garlic-hub-pi.json`, default is the GitHub release of the tag.
