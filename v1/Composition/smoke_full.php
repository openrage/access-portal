<?php

declare(strict_types=1);

/**
 * v1 end-to-end smoke entrypoint — fully-persisted composition.
 *
 * Dev/test only. Runs the v1 pipeline once on a hard-coded happy-path
 * fixture using DevPipelineFactory::buildFullyPersisted, which wires
 * ALL THREE layered adapters (PersistedEnrollmentBindingStore,
 * PersistedBoundaryAuditWriter via SplitBoundaryAuditWriter, and
 * PersistedEnvelopeLander), each over its own
 * InMemoryTenantPartitionedStorage substrate. The sentinel sink
 * stays empty on the happy path by construction; the persisted sinks
 * receive their tenant-scoped readback expectations.
 *
 * Failure surfaces one FAIL line per missed invariant and exits 1;
 * success prints `v1 smoke (fully persisted): OK` and exits 0;
 * environmental failure exits 2.
 *
 * NOT a production entrypoint. NOT a transport. NOT a route. NOT
 * wired into the pilot.
 */

namespace Throughline\V1\Composition;

use DateTimeImmutable;
use ErrorException;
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

// Promote warnings/notices/deprecations to ErrorException so they
// surface as unhandled exceptions during the smoke run.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

$failures = [];

try {
    // Hard-coded happy-path fixture (same shape as smoke.php / smoke_split.php).
    $tenantValue   = 'acme';
    $agentIdentity = 'agent-1';
    $envelopeId    = 'env-smoke-full-1';
    $keyMaterial   = str_repeat('k', 32);

    $binding = new EnrollmentBinding(
        $agentIdentity,
        new TenantScope($tenantValue),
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
    $handles = $factory->buildFullyPersisted(
        [$binding],
        [$tenantValue => $keyMaterial],
    );

    $receipt = $handles->pipeline->process($agentIdentity, $envelope);

    // Read back tenant-scoped state from each persisted surface.
    $records  = $handles->tenantScopedAuditWriter->recordsForTenant(new TenantScope($tenantValue));
    $landings = $handles->lander->landingsForTenant(new TenantScope($tenantValue));

    // Observable invariants.
    if (!$receipt->tenant->equals(new TenantScope($tenantValue))) {
        $failures[] = sprintf("receipt tenant '%s' does not equal expected '%s'", $receipt->tenant->value, $tenantValue);
    }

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

    // Unrelated tenant readback on the persisted audit side stays empty.
    $unrelatedRecords = $handles->tenantScopedAuditWriter->recordsForTenant(new TenantScope('beta'));
    if ($unrelatedRecords !== []) {
        $failures[] = sprintf("unrelated tenant persisted audit readback returned %d record(s); expected 0", count($unrelatedRecords));
    }

    // Sentinel side empty on the happy path — reflection inspection
    // (same idiom established in Step 44 / smoke_split.php).
    $rp           = new ReflectionProperty(InMemoryBoundaryAuditWriter::class, 'records');
    $sentinelRows = $rp->getValue($handles->sentinelAuditWriter);
    if (!is_array($sentinelRows) || $sentinelRows !== []) {
        $failures[] = sprintf(
            "sentinel sink expected 0 records on happy path, got %d",
            is_array($sentinelRows) ? count($sentinelRows) : -1,
        );
    }

    // Landing assertions on the persisted lander.
    if (count($landings) !== 1) {
        $failures[] = sprintf("expected 1 landing entry, got %d", count($landings));
    } else {
        if ($landings[0]->receipt->envelopeId !== $envelopeId) {
            $failures[] = sprintf("landing envelopeId '%s', expected '%s'", $landings[0]->receipt->envelopeId, $envelopeId);
        }
        if ($landings[0]->envelope->envelopeId !== $envelopeId) {
            $failures[] = sprintf("reconstructed envelope id '%s', expected '%s'", $landings[0]->envelope->envelopeId, $envelopeId);
        }
        if ($landings[0]->envelope->observationPayload !== $envelope->observationPayload) {
            $failures[] = "reconstructed envelope payload not byte-equal to input";
        }
    }

    $unrelatedLandings = $handles->lander->landingsForTenant(new TenantScope('beta'));
    if ($unrelatedLandings !== []) {
        $failures[] = sprintf("unrelated tenant landings returned %d entr(y/ies); expected 0", count($unrelatedLandings));
    }

    // Enrollment store re-verification: bound agent resolves; unknown
    // agent throws.
    try {
        $resolved = $handles->enrollmentStore->resolveForAgent($agentIdentity);
        if (!$resolved->tenant->equals(new TenantScope($tenantValue))) {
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

if ($failures === []) {
    echo 'v1 smoke (fully persisted): OK' . PHP_EOL;
    exit(0);
}

foreach ($failures as $f) {
    fwrite(STDERR, 'FAIL: ' . $f . PHP_EOL);
}
exit(1);
