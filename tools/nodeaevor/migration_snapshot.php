<?php
// Logical schema and row digests for the synthetic CI migration fixture only.
use Pterodactyl\Support\Testing\DisposableDatabaseGuard;
use Illuminate\Contracts\Console\Kernel;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$schema = getenv('DB_DATABASE');
if (!in_array($schema, ['nodeaevor_migration_source', 'nodeaevor_migration_target'], true)) {
    throw new RuntimeException('Unexpected fixture schema.');
}
$connection = config('database.default');
DisposableDatabaseGuard::assertSafe($app->environment(), $connection, config("database.connections.$connection"), getenv('NODEAEVOR_DISPOSABLE_DB'), $schema);
if (getenv('GITHUB_ACTIONS') !== 'true') {
    throw new RuntimeException('CI fixture required.');
}
$pdo = $app['db']->connection()->getPdo();
$pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$settings = $pdo->query('SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = DATABASE()')->fetch(PDO::FETCH_ASSOC);
if (!$settings) {
    throw new RuntimeException('Fixture schema not found.');
}
foreach (['TRIGGERS' => 'TRIGGER_SCHEMA', 'ROUTINES' => 'ROUTINE_SCHEMA', 'EVENTS' => 'EVENT_SCHEMA'] as $object => $column) {
    if ((int) $pdo->query("SELECT COUNT(*) FROM information_schema.$object WHERE $column = DATABASE()")->fetchColumn() !== 0) {
        throw new RuntimeException('Unexpected schema object; extend the comparison before qualification.');
    }
}
$tables = [];
foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as [$table, $type]) {
    if ($type !== 'BASE TABLE' || !preg_match('/\A[a-zA-Z0-9_]+\z/', $table)) {
        throw new RuntimeException('Unexpected fixture table or view.');
    }
    $ddl = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
    // MySQL's dump/restore can make an inherited column charset explicit.
    // Compare effective metadata independently, then normalize only that redundant
    // spelling at the start of the actual column definition (not defaults/comments).
    $columnsQuery = $pdo->prepare('SELECT COLUMN_NAME, ORDINAL_POSITION, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, CHARACTER_SET_NAME, COLLATION_NAME, EXTRA, GENERATION_EXPRESSION, COLUMN_COMMENT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION');
    $columnsQuery->execute([$table]);
    $columns = $columnsQuery->fetchAll(PDO::FETCH_ASSOC);
    if (!$columns) {
        throw new RuntimeException('Fixture table metadata missing.');
    }
    foreach ($columns as $column) {
        $charset = $column['CHARACTER_SET_NAME'];
        $collation = $column['COLLATION_NAME'];
        if ($charset === null || $collation === null) {
            continue;
        }
        $prefix = "\n  `" . str_replace('`', '``', $column['COLUMN_NAME']) . '` ' . $column['COLUMN_TYPE'];
        $ddl = str_replace($prefix . ' CHARACTER SET ' . $charset . ' COLLATE ' . $collation, $prefix . ' COLLATE ' . $collation, $ddl);
    }
    // Validate only the four reviewed additions, then compare all historical fields.
    $extensions = [
        'schedules' => ['nodeaevor_run_id', ['char(36)']],
        'tasks' => ['nodeaevor_author_id', ['int unsigned', 'int(10) unsigned']],
        'server_transfers' => ['nodeaevor_attempt', ['varchar(32)']],
        'subusers' => ['resource_scope', ['json', 'longtext']],
    ];
    $extended = $schema === 'nodeaevor_migration_target' && isset($extensions[$table]);
    if ($extended) {
        [$name, $types] = $extensions[$table];
        $extra = array_pop($columns);
        if ($extra['COLUMN_NAME'] !== $name || !in_array($extra['COLUMN_TYPE'], $types, true)
            || $extra['IS_NULLABLE'] !== 'YES' || !in_array($extra['COLUMN_DEFAULT'], [null, 'NULL'], true)
            || $extra['EXTRA'] !== '' || $extra['COLUMN_COMMENT'] !== '') {
            throw new RuntimeException("Unexpected migration extension on $table");
        }
        $ddl = preg_replace("/\n  `$name` [^\n]+,/", '', $ddl, 1, $removed);
        if ($removed !== 1) {
            throw new RuntimeException("Missing column definition on $table");
        }
        if ($table === 'server_transfers') {
            $ddl = preg_replace('/,\n  UNIQUE KEY `server_transfers_nodeaevor_attempt_unique` \(`nodeaevor_attempt`\)/', '', $ddl, 1, $removed);
            if ($removed !== 1) {
                throw new RuntimeException('Missing transfer attempt constraint.');
            }
        }
    }
    $rowHashes = [];
    $rows = $pdo->query("SELECT * FROM `$table`");
    while (($row = $rows->fetch(PDO::FETCH_NUM)) !== false) {
        if ($extended && array_pop($row) !== null) {
            throw new RuntimeException("Unexpected initial value on $table");
        }
        $rowHashes[] = hash('sha256', serialize($row));
        if (count($rowHashes) > 10000) {
            throw new RuntimeException('Fixture row budget exceeded.');
        }
    }
    sort($rowHashes, SORT_STRING);
    $tables[$table] = ['ddl' => hash('sha256', $ddl), 'ddl_text' => $ddl, 'columns' => hash('sha256', serialize($columns)), 'count' => count($rowHashes), 'rows' => hash('sha256', implode('', $rowHashes))];
}
if (isset($tables['nodeaevor_admin_documents'])) {
    $sections = $pdo->query("SELECT section FROM nodeaevor_admin_documents WHERE revision = 0 AND payload = '{}' ORDER BY section")->fetchAll(PDO::FETCH_COLUMN);
    if ($sections !== ['brand', 'module_catalog', 'modules', 'settings', 'templates']) {
        throw new RuntimeException('Unexpected initial admin configuration.');
    }
}
if (isset($tables['nodeaevor_status_publication'])) {
    $hidden = $pdo->query('SELECT COUNT(*) FROM nodeaevor_status_publication WHERE id = 1 AND revision = 0 AND published_revision = 0 AND draft IS NULL AND published IS NULL AND enabled = 0 AND subscriptions = 0')->fetchColumn();
    if ((int) $hidden !== 1) {
        throw new RuntimeException('Unexpected initial status publication.');
    }
}
ksort($tables, SORT_STRING);
$history = $pdo->query('SELECT id, migration, batch FROM migrations ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$ownership = isset($tables['nodeaevor_ownership']) ? $pdo->query('SELECT id, state, owner_id, claim_hash, claim_expires_at, claim_attempts, revision FROM nodeaevor_ownership')->fetchAll(PDO::FETCH_ASSOC) : null;
echo json_encode(['schema_defaults' => $settings, 'tables' => $tables, 'history' => $history, 'ownership' => $ownership], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
