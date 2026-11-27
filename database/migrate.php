<?php
/**
 * Command-line migration runner.
 *
 *   php database/migrate.php
 *
 * Applies pending schema migrations (the same ones config/db.php applies
 * automatically) and reports any legacy workshop dates that could not be
 * converted. Does not insert demo data. Refuses to run over HTTP.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Forbidden\n");
}

require_once __DIR__ . '/../config/db.php';

try {
    $pdo = dgConnect();
    echo "Connected to database '" . DB_NAME . "'." . PHP_EOL;

    $messages = runMigrations($pdo, function (string $message): void {
        echo '  ' . $message . PHP_EOL;
    });

    if ($messages === []) {
        echo "Schema is already up to date." . PHP_EOL;
    }

    $applied = $pdo->query("SELECT `version`, `applied_at` FROM `schema_migrations` ORDER BY `version`")->fetchAll();
    echo PHP_EOL . "Applied migrations:" . PHP_EOL;
    foreach ($applied as $row) {
        echo "  - {$row['version']} ({$row['applied_at']})" . PHP_EOL;
    }

    $legacy = dgWorkshopsMissingStartsAt($pdo);
    echo PHP_EOL . "Workshops without a structured start date (starts_at IS NULL): " . count($legacy) . PHP_EOL;
    foreach ($legacy as $row) {
        echo "  - #{$row['id']} \"{$row['title']}\" scheduled_date=\"{$row['scheduled_date']}\"" . PHP_EOL;
    }
    if ($legacy !== []) {
        echo "  These are preserved but cannot be registered for until starts_at is set, e.g.:" . PHP_EOL;
        echo "  UPDATE workshops SET starts_at = '2026-12-12 09:00:00' WHERE id = <id>;" . PHP_EOL;
    }

    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
