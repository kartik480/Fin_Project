#!/usr/bin/env bash
# Every 15 minutes: is the site up, is there room, is the last backup recent, does the malware scanner work? Calls ALERT_URL only when all is well.
set -uo pipefail
. /etc/fintrust/server.env; bad=0
say() { echo "PROBLEM: $1"; bad=1; }
code=$(curl -s -o /dev/null -m 20 -w '%{http_code}' --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/login") || true
[ "$code" = 200 ] || say "the website answered $code"
used=$(df --output=pcent /var/lib/fintrust | tail -1 | tr -dc 0-9); [ "$used" -lt 85 ] || say "the disk is $used% full"
last=$(cat /var/backups/fintrust/last-good 2>/dev/null || echo 0)
[ $(($(date +%s) - last)) -lt 100000 ] || say "no good backup in the last 28 hours"
openssl x509 -checkend 864000 -noout -in "/etc/letsencrypt/live/$DOMAIN/fullchain.pem" >/dev/null || say "the certificate ends within 10 days"
fintrust check-scanner >/dev/null || say "the malware scanner does not work, so every upload is refused"
grep -q '^AlertExceedsMax yes' /etc/clamav/clamd.conf || say "ClamAV lost its settings. Run deploy/clamd-settings.sh and restart clamav-daemon"
[ -n "$(find /var/lib/clamav -name 'daily.*' -mtime -4)" ] || say "the virus list is older than 4 days"
[ $bad = 0 ] || exit 1
if [ -n "${ALERT_URL:-}" ]; then curl -s -m 20 -o /dev/null "$ALERT_URL" || echo "Could not reach ALERT_URL"; fi
