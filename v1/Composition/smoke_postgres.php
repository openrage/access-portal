<?php

declare(strict_types=1);

/**
 * v1 end-to-end smoke entrypoint — Postgres composition.
 *
 * Dev/test only. Runs the v1 pipeline once on a hard-coded happy-path
 * fixture using DevPipelineFactory::buildOnPostgres, which wires
 * each layered adapter (PersistedEnrollmentBindingStore,
 * PersistedBoundaryAuditWriter via SplitBoundaryAuditWriter,
 * PersistedEnvelopeLander) over its own PostgresTenantPartitionedStorage
 * substrate. Three separate PDO instances are constructed from
 * V1_VERIFY_PG_DSN — the smoke proves the three-PDO factory
 * signature works.
 *
 * Env-driven skip discipline (mirrors Step 50's PG block):
 *   - V1_VERIFY_PG_DSN unset/empty → prints "pg_skipped: ..." and exits 0.
 *   - DSN names a system database (postgres, template0, template1)
 *     → prints "pg_skipped: refusing to use system database" and exits 0.
 *   - Otherwise: runs the smoke. Exits 0 with "v1 smoke (postgres): OK"
 *     on success; exits 1 with "FAIL: <reason>" lines on STDERR per
 *     missed invariant.
 *
 * Cleanup is the CALLER's responsibility. This entrypoint creates
 * one Postgres schema per run (v1_t_acme_<runid>) and prints the
 * schema name to STDOUT before exit so an operator can drop it
 * manually, or use a disposable test database. Performing DDL here
 * would trip Check G's narrowing (which exempts /v1/Adapter/Storage/
 * only, not /v1/Composition/). See Step 51.
 *
 * NOT a production entrypoint. NOT a transport. NOT a route. NOT
 * wired into the pilot.
 */

namespace Throughline\V1\Composition;

use DateTimeImmutable;
use ErrorException;
use PDO;
use ReflectionProperty;
use Throughline\V1\Adapter\Audit\InMemoryBoundaryAuditWriter;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Enrollment\EnrollmentBinding;
use Throughline\V1\Contract\Enrollment\EnrollmentBindingNotFound;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Contract\Tenant\TenantClaim;
use Throughline\V1\Contract\Tenant\TenantScope;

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

// Env-driven gate.
$dsn = getenv('V1_VERIFY_PG_DSN');
if (!is_string($dsn) || $dsn === '') {
    fwrite(STDOUT, 'pg_skipped: V1_VERIFY_PG_DSN not set' . PHP_EOL);
    exit(0);
}

$forbiddenDbs = ['postgres', 'template0', 'template1'];
if (preg_match('/dbname=([^;\s]+)/', $dsn, $m) === 1) {
    if (in_array(strtolower($m[1]), $forbiddenDbs, true)) {
        fwrite(STDOUT, 'pg_skipped: refusing to use system database' . PHP_EOL);
        exit(0);
    }
} else {
    fwrite(STDOUT, 'pg_skipped: refusing to use system database' . PHP_EOL);
    exit(0);
}

// Promote warnings/notices/deprecations to ErrorException for the
// duration of the smoke run.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$failures = [];
$runId    = bin2hex(random_bytes(4));
$tenantValue = 'acme_' . $runId;

try {
    $user = getenv('V1_VERIFY_PG_USER') ?: null;
    $pass = getenv('V1_VERIFY_PG_PASSWORD') ?: null;

    // Three separate PDO instances — proves the three-PDO factory
    // signature wires correctly. All three connect to the same
    // Postgres database in this smoke; production wiring may diverge.
    $auditPdo      = new PDO($dsn, $user, $pass);
    $enrollmentPdo = new PDO($dsn, $user, $pass);
    $landingPdo    = new PDO($dsn, $user, $pass);

    $tenantScope   = new TenantScope($tenantValue);
    $agentIdentity = 'agent-1';
    $envelopeId    = 'env-smoke-pg-' . $runId;
    $keyMaterial   = str_repeat('k', 32);

    $binding = new EnrollmentBinding(
        $agentIdentity,
        $tenantScope,
        Envelope::PRINCIPAL_CLASS_AGENT,
    );

    $envelope = new Envelope(
        Envelope::CONTRACT_VERSION_V1,
        $envelopeId,
        new TenantClaim($tenantValue),
        Envelope::PRINCIPAL_CLASS_AGENT,
        'ad',
        new DateTimeImmutable(),
        ['record_id' => 'r1'],
    );

    $factory = new DevPipelineFactory();
    $handles = $factory->buildOnPostgres(
        [$binding],
        [$tenantValue => $keyMaterial],
        $auditPdo,
        $enrollmentPdo,
        $landingPdo,
    );

    $receipt = $handles->pipeline->process($agentIdentity, $envelope);

    if (!$receipt->tenant->equals($tenantScope)) {
        $failures[] = sprintf("receipt tenant '%s' does not equal expected '%s'", $receipt->tenant->value, $tenantValue);
    }

    $records = $handles->tenantScopedAuditWriter->recordsForTenant($tenantScope);
    if (count($records) !== 3) {
        $failures[] = sprintf("expected 3 audit records on persisted side, got %d", count($records));
    } else {
        $expectedBoundaries = [
            BoundaryAuditVocabulary::BOUNDARY_INGRESS_ENVELOPE,
            BoundaryAuditVocabulary::BOUNDARY_INTERNAL_HANDOFF,
            BoundaryAuditVocabulary::BOUNDARY_LANDING,
        ];
        foreach ($expectedBoundaries as $i => $expectedBoundary) {
            $r   = $records[$i];
            $idx = $i + 1;
            if ($r->boundary !== $expectedBoundary) {
                $failures[] = sprintf("record #%d boundary '%s', expected '%s'", $idx, $r->boundary, $expectedBoundary);
            }
            if ($r->outcome !== BoundaryAuditVocabulary::OUTCOME_ACCEPTED) {
                $failures[] = sprintf("record #%d outcome '%s', expected accepted", $idx, $r->outcome);
            }
            if ($r->reasonCode !== BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE) {
                $failures[] = sprintf("record #%d reason '%s', expected clean acceptance", $idx, $r->reasonCode);
            }
            if ($r->principalClass !== BoundaryAuditVocabulary::PRINCIPAL_CLASS_AGENT) {
                $failures[] = sprintf("record #%d principalClass '%s', expected agent", $idx, $r->principalClass);
            }
        }
    }

    $unrelatedRecords = $handles->tenantScopedAuditWriter->recordsForTenant(new TenantScope('other_' . $runId));
    if ($unrelatedRecords !== []) {
        $failures[] = sprintf("unrelated tenant persisted audit returned %d record(s); expected 0", count($unrelatedRecords));
    }

    $rp           = new ReflectionProperty(InMemoryBoundaryAuditWriter::class, 'records');
    $sentinelRows = $rp->getValue($handles->sentinelAuditWriter);
    if (!is_array($sentinelRows) || $sentinelRows !== []) {
        $failures[] = sprintf(
            "sentinel sink expected 0 records on happy path, got %d",
            is_array($sentinelRows) ? count($sentinelRows) : -1,
        );
    }

    $landings = $handles->lander->landingsForTenant($tenantScope);
    if (count($landings) !== 1) {
        $failures[] = sprintf("expected 1 landing entry, got %d", count($landings));
    } else {
        if ($landings[0]->receipt->envelopeId !== $envelopeId) {
            $failures[] = sprintf("landing receipt envelopeId '%s', expected '%s'", $landings[0]->receipt->envelopeId, $envelopeId);
        }
        if ($landings[0]->envelope->envelopeId !== $envelopeId) {
            $failures[] = sprintf("reconstructed envelope id '%s', expected '%s'", $landings[0]->envelope->envelopeId, $envelopeId);
        }
        if ($landings[0]->envelope->observationPayload !== $envelope->observationPayload) {
            $failures[] = "reconstructed envelope payload not byte-equal to input";
        }
    }

    $unrelatedLandings = $handles->lander->landingsForTenant(new TenantScope('other_' . $runId));
    if ($unrelatedLandings !== []) {
        $failures[] = sprintf("unrelated tenant landings returned %d entr(y/ies); expected 0", count($unrelatedLandings));
    }

    try {
        $resolved = $handles->enrollmentStore->resolveForAgent($agentIdentity);
        if (!$resolved->tenant->equals($tenantScope)) {
            $failures[] = sprintf(
                "enrollment resolveForAgent('%s') returned tenant '%s', expected '%s'",
                $agentIdentity,
                $resolved->tenant->value,
                $tenantValue,
            );
        }
    } catch (\Throwable $e) {
        $failures[] = sprintf(
            "enrollment resolveForAgent('%s') threw unexpectedly: %s (%s)",
            $agentIdentity,
            get_class($e),
            $e->getMessage(),
        );
    }
    $sawNotFound = false;
    try {
        $handles->enrollmentStore->resolveForAgent('agent-2');
    } catch (EnrollmentBindingNotFound $e) {
        if ($e->reasonCode() !== 'no_binding_for_agent') {
            $failures[] = sprintf("enrollment resolveForAgent('agent-2') reason '%s', expected 'no_binding_for_agent'", $e->reasonCode());
        }
        $sawNotFound = true;
    } catch (\Throwable $e) {
        $failures[] = sprintf(
            "enrollment resolveForAgent('agent-2') threw %s (%s); expected EnrollmentBindingNotFound",
            get_class($e),
            $e->getMessage(),
        );
    }
    if (!$sawNotFound) {
        $failures[] = "enrollment resolveForAgent('agent-2') did not throw EnrollmentBindingNotFound";
    }
} finally {
    restore_error_handler();
}

// Cleanup is the caller's responsibility — print the schema name
// for operator awareness. See header for the rationale.
fwrite(STDOUT, sprintf('info: created schema v1_t_%s (caller responsible for cleanup)', $tenantValue) . PHP_EOL);

if ($failures === []) {
    echo 'v1 smoke (postgres): OK' . PHP_EOL;
    exit(0);
}

foreach ($failures as $f) {
    fwrite(STDERR, 'FAIL: ' . $f . PHP_EOL);
}
exit(1);
