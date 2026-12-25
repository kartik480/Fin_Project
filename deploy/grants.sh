#!/usr/bin/env bash
# Gives the website's database login its rights. Run as root after setup and after every database change.
# It can add audit entries and reports but never change or delete them, so nobody can rewrite history through the website.
set -euo pipefail
db=${1:-fintrust_india}; who="'${2:-fintrust_app}'@'localhost'"
{
    for t in $(mysql -N -e "SELECT table_name FROM information_schema.tables WHERE table_schema='$db'"); do
        case $t in
            users|api_keys|verifications|findings|tenants|account_checks|account_consents) r="SELECT, INSERT, UPDATE" ;; # tenants: only to lock a row while the audit log is written
            api_requests|login_attempts|recovery_codes) r="SELECT, INSERT, DELETE" ;;
            schema_migrations) r="SELECT" ;;
            statement_transactions) r="SELECT, INSERT, UPDATE (narration, narration_enc)" ;; # to remove old descriptions, never amounts
            country_rules|bank_directory) r="SELECT" ;;
            countries|providers|provider_methods) r="SELECT, INSERT, UPDATE" ;; # YEEDI's administrator
            account_names) r="SELECT, INSERT, UPDATE (returned_enc, given_normal_enc, returned_normal_enc)" ;; # to remove old names, never results
            provider_calls) r="SELECT (id, tenant_id, check_id, provider_id, environment, status, error_code, cost, currency, created_at, sent_at, answered_at), INSERT, UPDATE (answer_enc)" ;; # puts calls in the queue; update only for bin/purge.php
            provider_webhooks) r="SELECT (id, tenant_id, check_id, provider_id, handled_at), INSERT, UPDATE (body_enc)" ;; # saves what came in; update only for bin/purge.php
            provider_credentials) r="SELECT (id, provider_id, environment, version_no, last4, is_active, created_at), INSERT, UPDATE (secrets_enc, is_active)" ;; # the website can save provider keys but never read them
            *) r="SELECT, INSERT" ;;
        esac
        echo "GRANT $r ON \`$db\`.\`$t\` TO $who;"
    done
} | mysql
echo "Rights set for $who."
