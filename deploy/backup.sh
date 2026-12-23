#!/usr/bin/env bash
# Daily backup, encrypted for a key whose private half is NOT on this server. Nothing readable touches the disk.
# app_key is left out on purpose: keep it apart from the backups.
set -euo pipefail; umask 077
. /etc/fintrust/server.env
key=/etc/fintrust/backup-public.asc; name=fintrust-$(date -u +%Y%m%d-%H%M%S)
[ -f "$key" ] || { echo "No backup made: $key is missing. See SERVER.md, step 5."; exit 1; }
cd /var/backups/fintrust
# A new server has no key folder, and gpg stops without one.
export GNUPGHOME=/var/backups/fintrust/.gnupg; mkdir -p "$GNUPGHOME"
lock() { gpg --batch --quiet --no-options --trust-model always --recipient-file "$key" --output "$1" --encrypt; }
# A name ending in .part is a backup that did not finish.
mysqldump --single-transaction --routines --hex-blob --no-tablespaces --set-gtid-purged=OFF fintrust_india | lock "$name.sql.gpg.part"
tar -C /var/lib/fintrust -cf - storage | lock "$name.files.gpg.part"
for k in sql files; do mv "$name.$k.gpg.part" "$name.$k.gpg"; done
if [ -n "${S3_BUCKET:-}" ]; then for k in sql files; do aws s3 cp --only-show-errors "$name.$k.gpg" "s3://$S3_BUCKET/"; done; fi
# Also proves each day that every stored document opens, and that no audit entry or report was changed.
fintrust check-data
find /var/backups/fintrust -maxdepth 1 -type f -name 'fintrust-*.gpg*' -mtime "+${KEEP_DAYS:-14}" -delete
date +%s > last-good
echo "Backup $name is complete."
