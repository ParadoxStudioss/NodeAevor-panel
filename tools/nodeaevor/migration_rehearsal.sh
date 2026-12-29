#!/usr/bin/env bash
# CI-only disposable source/copy/restore rehearsal. Never target a real installation.
set -euo pipefail
cd "$(dirname "$0")/../.."
[[ ${GITHUB_ACTIONS:-} == true && ${NODEAEVOR_DISPOSABLE_DB:-} == 1 && ${APP_ENV:-} == testing ]] || { echo 'Requires isolated GitHub Actions fixture consent' >&2; exit 1; }
[[ ${DB_HOST:-} == 127.0.0.1 && ${DB_USERNAME:-} == root && ${DB_PASSWORD:-} == nodeaevor-ci-fixture-only ]] || { echo 'Wrong fixture connection' >&2; exit 1; }
[[ -z ${DB_URL:-} && -z ${DATABASE_URL:-} && -z ${DB_SOCKET:-} && -z ${DOCKER_HOST:-} && -z ${DOCKER_CONTEXT:-} ]] || { echo 'External connection override refused' >&2; exit 1; }
[[ $(docker context show) == default && ${FIXTURE_CONTAINER:-} =~ ^[a-f0-9]{64}$ ]] || { echo 'Invalid fixture container/context' >&2; exit 1; }
image=$(docker inspect --format '{{.Config.Image}}' "$FIXTURE_CONTAINER")
case "$image" in mariadb:10.11|mariadb:11.4|mysql:8.0) ;; *) echo 'Unexpected database image' >&2; exit 1;; esac
# The database service must expose the same port that the application uses.
[[ $(docker inspect --format '{{(index (index .NetworkSettings.Ports "3306/tcp") 0).HostPort}}' "$FIXTURE_CONTAINER") == "${DB_PORT:-}" ]] || { echo 'Fixture port mismatch' >&2; exit 1; }
client=mysql; dump=mysqldump
if [[ "$image" == mariadb:* ]]; then client=mariadb; dump=mariadb-dump; fi
sql() { docker exec -i -e MYSQL_PWD="$DB_PASSWORD" "$FIXTURE_CONTAINER" "$client" -uroot "$@"; }
dump_options=(--single-transaction --skip-comments --skip-dump-date --order-by-primary --skip-extended-insert)
if [[ "$image" == mysql:* ]]; then dump_options+=(--set-gtid-purged=OFF --no-tablespaces); fi
backup() { docker exec -e MYSQL_PWD="$DB_PASSWORD" "$FIXTURE_CONTAINER" "$dump" -uroot "${dump_options[@]}" "$1"; }
snapshot() { DB_DATABASE="$1" php tools/nodeaevor/migration_snapshot.php; }
work=$(mktemp -d); chmod 700 "$work"; trap 'rm -rf "$work"' EXIT
# CREATE (not CREATE IF NOT EXISTS): pre-existing fixture databases are a failure.
sql -e 'CREATE DATABASE nodeaevor_migration_source; CREATE DATABASE nodeaevor_migration_target;'
export DB_DATABASE=nodeaevor_migration_source
# Qualify the exact stock source tree before running its install commands.
expected_tree=54a15af502f576b6da7e6372a0535f7a10917ccb
stock_ref=''
for ref in refs/remotes/origin/upstream refs/heads/upstream; do
  if [[ $(git rev-parse "$ref^{tree}" 2>/dev/null || true) == "$expected_tree" ]]; then stock_ref="$ref"; break; fi
done
# A stage branch may be published without exposing upstream release workflows.
if [[ -z "$stock_ref" ]]; then
  while IFS= read -r ref; do
    if [[ $(git rev-parse "$ref^{tree}") == "$expected_tree" ]]; then stock_ref="$ref"; break; fi
  done < <(git rev-list --max-count=200 HEAD)
fi
[[ -n "$stock_ref" ]] || { echo 'Verified stock source tree unavailable' >&2; exit 1; }
mkdir "$work/stock"
git archive "$stock_ref" | tar -xf - -C "$work/stock"
cp "$work/stock/.env.ci" "$work/stock/.env"
(cd "$work/stock" && composer install --no-interaction --no-progress --prefer-dist && php artisan migrate --force && php artisan db:seed --force)
php tools/nodeaevor/migration_fixture.php seed
php tools/nodeaevor/migration_fixture.php verify-source
snapshot nodeaevor_migration_source > "$work/source.json"
backup nodeaevor_migration_source > "$work/source.sql"
sql nodeaevor_migration_target < "$work/source.sql"
export DB_DATABASE=nodeaevor_migration_target
php artisan migrate --force
php tools/nodeaevor/migration_fixture.php verify-target
# Compare logical schema and every row, not vendor-specific dump wrappers.
snapshot nodeaevor_migration_target > "$work/target.json"
snapshot nodeaevor_migration_source > "$work/source-after.json"
python3 - "$work" <<'PY_COMPARE'
import json, pathlib, sys, re
root = pathlib.Path(sys.argv[1])
source = json.loads((root / 'source.json').read_text())
after = json.loads((root / 'source-after.json').read_text())
target = json.loads((root / 'target.json').read_text())
assert source == after, 'Source fixture changed during migration'
assert source['schema_defaults'] == target['schema_defaults'], 'Database defaults changed'
additions = {
    'nodeaevor_admin_documents',
    'nodeaevor_admin_operations',
    'nodeaevor_admin_revisions',
    'nodeaevor_announcement_revisions',
    'nodeaevor_announcements',
    'nodeaevor_console_snapshots',
    'nodeaevor_customer_group_members',
    'nodeaevor_customer_groups',
    'nodeaevor_dns_events',
    'nodeaevor_dns_records',
    'nodeaevor_egg_approvals',
    'nodeaevor_egg_reviews',
    'nodeaevor_external_identities',
    'nodeaevor_file_versions',
    'nodeaevor_fleet_entries',
    'nodeaevor_identity_challenges',
    'nodeaevor_incident_events',
    'nodeaevor_incident_heartbeat',
    'nodeaevor_incident_maintenance',
    'nodeaevor_incident_policies',
    'nodeaevor_incident_state',
    'nodeaevor_incidents',
    'nodeaevor_install_attempts',
    'nodeaevor_install_events',
    'nodeaevor_mcp_approvals',
    'nodeaevor_mcp_events',
    'nodeaevor_minecraft_automatic_updates',
    'nodeaevor_minecraft_cutovers',
    'nodeaevor_minecraft_plans',
    'nodeaevor_minecraft_preparations',
    'nodeaevor_minecraft_receipts',
    'nodeaevor_node_credential_events',
    'nodeaevor_node_enrollments',
    'nodeaevor_node_health',
    'nodeaevor_node_health_events',
    'nodeaevor_node_rollups',
    'nodeaevor_node_samples',
    'nodeaevor_notice_attempts',
    'nodeaevor_notice_audit',
    'nodeaevor_notice_bridge',
    'nodeaevor_notice_events',
    'nodeaevor_notice_ingested',
    'nodeaevor_notice_outbox',
    'nodeaevor_notice_preferences',
    'nodeaevor_notice_receipts',
    'nodeaevor_notice_routes',
    'nodeaevor_owner_events',
    'nodeaevor_ownership',
    'nodeaevor_passkeys',
    'nodeaevor_probe_windows',
    'nodeaevor_provision_requests',
    'nodeaevor_resource_events',
    'nodeaevor_resource_splits',
    'nodeaevor_restore_attempts',
    'nodeaevor_role_events',
    'nodeaevor_role_memberships',
    'nodeaevor_roles',
    'nodeaevor_schedule_receipts',
    'nodeaevor_security_events',
    'nodeaevor_server_group_members',
    'nodeaevor_server_groups',
    'nodeaevor_sessions',
    'nodeaevor_settings_events',
    'nodeaevor_staff_credentials',
    'nodeaevor_staff_power_receipts',
    'nodeaevor_status_audit',
    'nodeaevor_status_days',
    'nodeaevor_status_mail_budget',
    'nodeaevor_status_observations',
    'nodeaevor_status_publication',
    'nodeaevor_status_snapshot',
    'nodeaevor_status_subscribers',
    'nodeaevor_transfer_events',
    'nodeaevor_trusted_devices',
    'nodeaevor_workflow_events',
    'nodeaevor_workflow_reservations',
    'nodeaevor_workflow_runs',
    'nodeaevor_workflow_trigger_receipts',
    'nodeaevor_workflow_triggers',
    'nodeaevor_workspace_preferences',
}
assert set(target['tables']) == set(source['tables']) | additions, 'Unexpected table additions/removals'
assert not additions.intersection(source['tables']), 'Unexpected stock table collision'
assert target['tables']['nodeaevor_admin_documents']['count'] == 5
assert target['tables']['nodeaevor_status_publication']['count'] == 1
for table in additions - {'nodeaevor_ownership', 'nodeaevor_admin_documents', 'nodeaevor_status_publication'}:
    assert target['tables'][table]['count'] == 0, f'Unexpected data in {table}'
assert source['ownership'] is None
assert target['ownership'] == [{'id':'1','state':'legacy','owner_id':None,'claim_hash':None,'claim_expires_at':None,'claim_attempts':'0','revision':'0'}], 'Migration must not grant ownership'
assert target['tables']['nodeaevor_owner_events']['count'] == 0, 'Unexpected ownership event'
old_history = source['history']
new_history = target['history']
assert new_history[:len(old_history)] == old_history, 'Historical migration ledger changed'
expected_migrations = [
    '2026_12_15_130000_create_nodeaevor_ownership',
    '2026_12_15_140000_create_nodeaevor_sessions',
    '2026_12_15_140100_create_nodeaevor_roles',
    '2026_12_15_140200_create_nodeaevor_staff_credentials',
    '2026_12_15_140300_create_nodeaevor_security_events',
    '2026_12_15_150000_create_nodeaevor_trusted_devices',
    '2026_12_15_160000_create_nodeaevor_passkeys',
    '2026_12_15_160100_create_nodeaevor_external_identities',
    '2026_12_15_180800_create_nodeaevor_restore_attempts',
    '2026_12_15_190000_create_nodeaevor_schedule_receipts',
    '2026_12_15_190100_create_nodeaevor_workflow_runs',
    '2026_12_15_190200_create_nodeaevor_workflow_triggers',
    '2026_12_15_200000_add_nodeaevor_resource_scope',
    '2026_12_15_200100_create_nodeaevor_workflow_reservations',
    '2026_12_15_200200_create_nodeaevor_resource_events',
    '2026_12_15_210000_create_nodeaevor_admin_revisions',
    '2026_12_15_210100_create_nodeaevor_settings_events',
    '2026_12_15_220000_create_nodeaevor_install_events',
    '2026_12_15_230000_create_nodeaevor_install_attempts',
    '2026_12_15_230100_create_nodeaevor_admin_operations',
    '2026_12_15_230200_create_nodeaevor_egg_approvals',
    '2026_12_16_000000_create_nodeaevor_transfer_events',
    '2026_12_16_010000_create_nodeaevor_fleet_entries',
    '2026_12_16_020000_create_nodeaevor_node_enrollments',
    '2026_12_16_030000_create_nodeaevor_server_groups',
    '2026_12_16_040000_create_nodeaevor_resource_splits',
    '2026_12_16_050000_create_nodeaevor_dns_records',
    '2026_12_16_060000_create_nodeaevor_telemetry',
    '2026_12_16_070000_create_nodeaevor_communications',
    '2026_12_16_080000_create_nodeaevor_incidents',
    '2026_12_16_090000_create_nodeaevor_public_status',
    '2026_12_16_100000_create_nodeaevor_minecraft_plans',
    '2026_12_16_110000_create_nodeaevor_minecraft_receipts',
    '2026_12_16_120000_add_nodeaevor_minecraft_receipt_health',
    '2026_12_16_130000_create_nodeaevor_minecraft_preparations',
    '2026_12_16_140000_create_nodeaevor_minecraft_cutovers',
    '2026_12_16_150000_add_nodeaevor_minecraft_runtime_transaction',
    '2026_12_16_160000_create_nodeaevor_minecraft_automatic_updates',
    '2026_12_16_170000_create_nodeaevor_customer_groups',
    '2026_12_16_180000_create_nodeaevor_file_versions',
    '2026_12_16_180100_add_nodeaevor_scoped_power',
    '2026_12_21_090000_create_nodeaevor_workspace_preferences',
    '2026_12_21_090100_create_nodeaevor_console_snapshots',
    '2026_12_22_090000_add_nodeaevor_mcp_credentials',
    '2026_12_22_100000_preload_nodeveyr_egg',
]
new_rows = new_history[len(old_history):]
assert [row['migration'] for row in new_rows] == expected_migrations, 'Unexpected migration ledger additions'
for offset, row in enumerate(new_rows, 1):
    assert int(row['id']) == int(old_history[-1]['id']) + offset
    assert int(row['batch']) == max(int(item['batch']) for item in old_history) + 1
for table, old in source['tables'].items():
    new = target['tables'][table]
    if table == 'migrations':
        def normalize_ledger_ddl(value):
            return re.sub(r' AUTO_INCREMENT=\d+(?= DEFAULT CHARSET=)', '', value)
        assert normalize_ledger_ddl(old['ddl_text']) == normalize_ledger_ddl(new['ddl_text']), 'Migration ledger schema changed'
        assert old['columns'] == new['columns'] and old['count'] + len(expected_migrations) == new['count'], 'Migration ledger metadata changed'
    else:
        assert old == new, f'Historical table {table}: schema or rows changed'

PY_COMPARE
echo 'Fixture copy and additive ownership/session/role migrations preserved all historical rows/schema. No ownership, sessions, roles or tokens were granted. No production data was used.'
