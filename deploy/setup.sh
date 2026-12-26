#!/usr/bin/env bash
# Sets up an EMPTY Ubuntu 26.04 server. Run once as root: bash /srv/fintrust/app/deploy/setup.sh statements.example.com
# The guide is SERVER.md. Nothing here sends data anywhere except certbot, which asks you first.
set -euo pipefail
domain=${1:-}; app=/srv/fintrust/app; here=$app/deploy
stop() { echo "$1" >&2; exit 1; }
[ "$(id -u)" = 0 ] || stop "Run this as root."
[[ $domain =~ ^[a-z0-9-]+(\.[a-z0-9-]+)+$ ]] || stop "Give the domain name, such as statements.example.com."
[ -f "$here/setup.sh" ] || stop "Put the program in $app first."
[ ! -e /etc/fintrust ] || stop "Setup already ran on this server. To update the program, see SERVER.md."
. /etc/os-release; [ "$VERSION_ID" = 26.04 ] || stop "Made for Ubuntu 26.04. This is $PRETTY_NAME."

export DEBIAN_FRONTEND=noninteractive
apt-get update -q
apt-get install -yq nginx php-fpm php-cli php-mysql php-mbstring php-xml php-sqlite3 php-curl mysql-server poppler-utils tesseract-ocr clamav-daemon clamav-freshclam certbot gpg cron chrony curl unattended-upgrades
v=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')

# The website account owns its data and nothing else. The program itself belongs to root, so the website cannot change it.
id fintrust >/dev/null 2>&1 || useradd --system --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin fintrust
chown -R root:root /srv/fintrust; chmod -R u=rwX,go=rX /srv/fintrust
install -d -o root -g fintrust -m 750 /etc/fintrust
install -d -o root -g root -m 711 /var/lib/fintrust
install -d -o fintrust -g fintrust -m 700 /var/lib/fintrust/storage /var/lib/fintrust/sessions
install -d -o root -g root -m 700 /var/backups/fintrust
install -o root -g root -m 600 "$here/server.env.example" /etc/fintrust/server.env
sed -i "s/^DOMAIN=.*/DOMAIN=$domain/" /etc/fintrust/server.env

# Malware scanner. It starts only after its virus list has arrived, and no list means no setup.
systemctl stop clamav-freshclam
freshclam
bash "$here/clamd-settings.sh"
install -d /etc/systemd/system/clamav-daemon.service.d
install -m 644 "$here/clamd-service.conf" /etc/systemd/system/clamav-daemon.service.d/fintrust.conf
systemctl daemon-reload
systemctl enable -q clamav-daemon clamav-freshclam
systemctl restart clamav-freshclam clamav-daemon.socket clamav-daemon

# Database: reached through a local socket only. The website's login gets exactly the rights in grants.sh.
install -m 644 "$here/mysql.cnf" /etc/mysql/mysql.conf.d/zz-fintrust.cnf
systemctl restart mysql
pass=$(openssl rand -hex 24)
mysql -e "CREATE DATABASE fintrust_india CHARACTER SET utf8mb4"
mysql fintrust_india < "$app/database/schema.sql"
mysql <<< "CREATE USER 'fintrust_app'@'localhost' IDENTIFIED BY '$pass'"
(umask 027; DBPASS=$pass php -r '
$c = ["db" => ["dsn" => "mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=fintrust_india;charset=utf8mb4", "user" => "fintrust_app", "pass" => getenv("DBPASS")],
    "app_key" => base64_encode(random_bytes(32)), "storage_dir" => "/var/lib/fintrust/storage", "max_upload_mb" => 15, "retention_days" => 90, "description_days" => 90,
    "poppler_dir" => "", "tesseract_dir" => "", "clamd_address" => "unix:///run/clamav/clamd.ctl", "review_all" => true, "trusted_proxies" => []];
echo "<?php\n// Private. Keep a copy of app_key in a safe place away from this server.\nreturn ", var_export($c, true), ";\n";' > /etc/fintrust/config.php)
chown root:fintrust /etc/fintrust/config.php; chmod 640 /etc/fintrust/config.php
install -m 755 "$here/fintrust" /usr/local/bin/fintrust
fintrust check-scanner 240 || stop "Setup stopped: the malware scanner does not work. See: journalctl -u clamav-daemon"
fintrust migrate mark
bash "$here/grants.sh"

# PHP
install -m 644 "$here/php-pool.conf" "/etc/php/$v/fpm/pool.d/fintrust.conf"
[ ! -f "/etc/php/$v/fpm/pool.d/www.conf" ] || mv "/etc/php/$v/fpm/pool.d/www.conf" "/etc/php/$v/fpm/pool.d/www.conf.off"
install -d "/etc/systemd/system/php$v-fpm.service.d"
install -m 644 "$here/php-service.conf" "/etc/systemd/system/php$v-fpm.service.d/fintrust.conf"

# Certificate, then the web server
if [ ! -f "/etc/letsencrypt/live/$domain/fullchain.pem" ]; then
    names=(-d "$domain"); [[ $domain == *.*.* ]] || names+=(-d "www.$domain") # yeedi.com also gets www.yeedi.com
    certbot certonly --standalone "${names[@]}" --pre-hook "systemctl stop nginx" --post-hook "systemctl start nginx"
fi
sed "s/DOMAIN/$domain/g" "$here/nginx.conf" > /etc/nginx/sites-available/fintrust
ln -s /etc/nginx/sites-available/fintrust /etc/nginx/sites-enabled/fintrust
[ ! -e /etc/nginx/sites-enabled/default ] || unlink /etc/nginx/sites-enabled/default
nginx -t

# Logs for 180 days, daily jobs, automatic security updates
install -d /etc/systemd/journald.conf.d; install -m 644 "$here/journald.conf" /etc/systemd/journald.conf.d/fintrust.conf
install -m 644 "$here/cron" /etc/cron.d/fintrust
printf 'APT::Periodic::Update-Package-Lists "1";\nAPT::Periodic::Unattended-Upgrade "1";\n' > /etc/apt/apt.conf.d/20auto-upgrades
systemctl daemon-reload
systemctl restart systemd-journald "php$v-fpm" nginx
systemctl enable -q "php$v-fpm" nginx mysql cron chrony
echo "Ready. Next: fintrust install   (creates the organisation and its administrator), then follow SERVER.md from step 4."
