#!/usr/bin/env bash
# Restores a backup on another machine that has the private backup key. It never overwrites anything.
# bash restore.sh /path/fintrust-20261223-021500 new_database /path/to/new-folder
set -euo pipefail; umask 077
from=${1:-}; db=${2:-}; to=${3:-}
stop() { echo "$1" >&2; exit 1; }
[ -f "$from.sql.gpg" ] && [ -f "$from.files.gpg" ] || stop "Both $from.sql.gpg and $from.files.gpg are needed."
[[ $db =~ ^[a-z0-9_]{1,60}$ ]] || stop "Give a name for the new database, in small letters."
[ -n "$to" ] && [ ! -e "$to" ] || stop "Give a folder that does not exist yet."
[ -z "$(mysql -N -e "SELECT schema_name FROM information_schema.schemata WHERE schema_name='$db'")" ] || stop "The database $db already exists."
mysql -e "CREATE DATABASE \`$db\` CHARACTER SET utf8mb4"
gpg --quiet --decrypt "$from.sql.gpg" | mysql "$db"
mkdir -p "$to"; gpg --quiet --decrypt "$from.files.gpg" | tar -C "$to" -xf -
echo "Restored to the database $db and the folder $to/storage. Next: SERVER.md, step 6, to prove it."
