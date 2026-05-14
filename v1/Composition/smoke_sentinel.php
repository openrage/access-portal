<?php

declare(strict_types=1);

/**
 * Operator-facing connectivity smoke for the persistent sentinel audit
 * substrate (PostgresSentinelAuditStorage, Step 98 / Step 99).
 *
 * Distinct from /v1/Composition/smoke_postgres.php (which exercises the
 * full pipeline composition under V1_VERIFY_PG_DSN). This smoke is a
 * one-shot connectivity check operators run at deployment time to
 * verify the sentinel substrate works against their production Postgres
 * before the pipeline is invoked.
 *
 * Operator env vars (distinct from V1_VERIFY_PG_DSN by design — the
 * production DSN may differ from the verify DSN):
 *   - V1_SENTINEL_SMOKE_DSN       (required; PDO DSN to Postgres)
 *   - V1_SENTINEL_SMOKE_USER      (optional; PDO username)
 *   - V1_SENTINEL_SMOKE_PASSWORD  (optional; PDO password)
 *
 * Discipline (mirrors smoke_postgres.php's gating):
 *   - DSN unset/empty               → "sentinel_skipped: V1_SENTINEL_SMOKE_DSN not set", exit 0.
 *   - DSN names a system database   → "sentinel_skipped: refusing system database", exit 0.
 *   - Otherwise runs the smoke.     → "v1 smoke (sentinel): OK", exit 0 on success.
 *   - Any failure                   → "FAIL: <reason>" on STDERR, exit 1.
 *   - Cleanup error after main path → "WARN: cleanup failed - ..." on STDERR (never masks verdict).
 *
 * The probe record is identified by an opaque authenticatedPrincipalIdentity
 * (a hex-suffixed string); BoundaryAuditRecord has no envelopeId field, so
 * this field is the discriminating handle on round-trip readback.
 *
 * NOT a production entrypoint. NOT a transport. NOT a route. NOT wired
 * into the pilot.
 */

namespace Throughline\V1\Composition;

use DateTimeImmutable;
use ErrorException;
use PDO;
use PDOException;
use Throughline\V1\Adapter\Storage\PostgresSentinelAuditStorage;
use Throughline\V1\Audit\BoundaryAuditRecord;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Storage\StorageFailed;

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, 'FAIL: smoke must run under CLI SAPI' . PHP_EOL);
    exit(2);
}

$autoloadFile = __DIR__ . '/../../vendor/autoload.php';
if (!is_file($autoloadFile)) {
    fwrite(STDERR, 'FAIL: vendor/autoload.php missing — run composer dump-autoload -o' . PHP_EOL);
    exit(2);
}
require $autoloadFile;

$dsn = getenv('V1_SENTINEL_SMOKE_DSN');
if (!is_string($dsn) || $dsn === '') {
    fwrite(STDOUT, 'sentinel_skipped: V1_SENTINEL_SMOKE_DSN not set' . PHP_EOL);
    exit(0);
}

$forbiddenDbs = ['postgres', 'template0', 'template1'];
if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
    if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
        fwrite(STDOUT, 'sentinel_skipped: refusing system database' . PHP_EOL);
        exit(0);
    }
} else {
    fwrite(STDOUT, 'sentinel_skipped: refusing system database' . PHP_EOL);
    exit(0);
}

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$user = getenv('V1_SENTINEL_SMOKE_USER') ?: null;
$password = getenv('V1_SENTINEL_SMOKE_PASSWORD') ?: null;

$cleanup = static function (?PDO $pdo): void {
    if ($pdo === null) {
        return;
    }
    try {
        $pdo->exec('DROP TABLE IF EXISTS "v1_sentinel_audit"');
    } catch (PDOException $ce) {
        fwrite(STDERR, 'WARN: cleanup failed - ' . $ce->getMessage() . PHP_EOL);
    }
};

$pdo = null;
$failures = [];

try {
    try {
        $pdo = new PDO($dsn, $user, $password);
    } catch (PDOException $e) {
        fwrite(STDERR, 'FAIL: connection error - ' . $e->getMessage() . PHP_EOL);
        exit(1);
    }

    try {
        $storage = new PostgresSentinelAuditStorage($pdo);
    } catch (StorageFailed $e) {
        fwrite(STDERR, 'FAIL: storage construction failed - ' . $e->getMessage() . PHP_EOL);
        $cleanup($pdo);
        exit(1);
    }

    $probeIdentity = 'smoke-probe-' . bin2hex(random_bytes(4));
    $probe = new BoundaryAuditRecord(
        tenant:                          BoundaryAuditVocabulary::NO_TENANT_CONTEXT,
        boundary:                        BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
        principalClass:                  BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT,
        authenticatedPrincipalIdentity:  $probeIdentity,
        outcome:                         BoundaryAuditVocabulary::OUTCOME_REJECTED,
        reasonCode:                      'unauthenticated_agent',
        occurredAt:                      new DateTimeImmutable(),
    );

    try {
        $storage->append($probe);
    } catch (StorageFailed $e) {
        fwrite(STDERR, 'FAIL: append failed - ' . $e->getMessage() . PHP_EOL);
        $cleanup($pdo);
        exit(1);
    }

    try {
        $records = $storage->readAll();
    } catch (StorageFailed $e) {
        fwrite(STDERR, 'FAIL: readAll failed - ' . $e->getMessage() . PHP_EOL);
        $cleanup($pdo);
        exit(1);
    }

    $found = false;
    foreach ($records as $r) {
        if ($r->authenticatedPrincipalIdentity === $probeIdentity) {
            $found = true;
            break;
        }
    }

    if (!$found) {
        fwrite(STDERR, 'FAIL: probe record not found in readAll' . PHP_EOL);
        $cleanup($pdo);
        exit(1);
    }
} finally {
    restore_error_handler();
}

$cleanup($pdo);

echo 'v1 smoke (sentinel): OK' . PHP_EOL;
exit(0);
