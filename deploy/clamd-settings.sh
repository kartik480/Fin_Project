#!/usr/bin/env bash
# Puts the lines of clamd.conf into the server's ClamAV settings, in place of the same settings there.
# AlertExceedsMax matters most: without it ClamAV calls a file that it only partly scanned OK.
set -euo pipefail
while read -r name value; do
    sed -i "/^$name /d" /etc/clamav/clamd.conf
    echo "$name $value" >> /etc/clamav/clamd.conf
done < "$(dirname "$0")/clamd.conf"
