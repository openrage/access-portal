<?php

declare(strict_types=1);

/**
 * v1 end-to-end smoke entrypoint.
 *
 * Dev/test only. Runs the v1 pipeline once on a hard-coded happy-path
 * fixture using DevPipelineFactory + the five in-memory adapters,
 * then reads back tenant-scoped audit and landing state and asserts
 * the observable invariants. Failure surfaces one FAIL line per
 * missed invariant and exits 1; success prints `v1 smoke: OK` and
 * exits 0.
 *
 * NOT a production entrypoint. NOT a transport. NOT a route. NOT
 * wired into the pilot.
 */

namespace Throughline\V1\Composition;

use DateTimeImmutable;
use ErrorException;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Enrollment\EnrollmentBinding;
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
    // Hard-coded happy-path fixture.
    $tenantValue     = 'acme';
    $agentIdentity   = 'agent-1';
    $envelopeId      = 'env-smoke-1';
    $keyMaterial     = str_repeat('k', 32);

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
    $handles = $factory->buildWithRecorders(
        [$binding],
        [$tenantValue => $keyMaterial],
    );

    $receipt = $handles->pipeline->process($agentIdentity, $envelope);

    // Read back tenant-scoped state.
    $records  = $handles->auditWriter->recordsForTenant(new TenantScope($tenantValue));
    $landings = $handles->lander->landingsForTenant(new TenantScope($tenantValue));

    // Observable invariants.
    if (!$receipt->tenant->equals(new TenantScope($tenantValue))) {
        $failures[] = sprintf("receipt tenant '%s' does not equal expected '%s'", $receipt->tenant->value, $tenantValue);
    }

    if (count($records) !== 3) {
        $failures[] = sprintf("expected 3 audit records, got %d", count($records));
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
        }
    }

    if (count($landings) !== 1) {
        $failures[] = sprintf("expected 1 landing entry, got %d", count($landings));
    } elseif ($landings[0]->receipt->envelopeId !== $envelopeId) {
        $failures[] = sprintf("landing envelopeId '%s', expected '%s'", $landings[0]->receipt->envelopeId, $envelopeId);
    }

    $unrelatedRecords  = $handles->auditWriter->recordsForTenant(new TenantScope('beta'));
    $unrelatedLandings = $handles->lander->landingsForTenant(new TenantScope('beta'));
    if ($unrelatedRecords !== []) {
        $failures[] = sprintf("unrelated tenant audit returned %d record(s); expected 0", count($unrelatedRecords));
    }
    if ($unrelatedLandings !== []) {
        $failures[] = sprintf("unrelated tenant landings returned %d entr(y/ies); expected 0", count($unrelatedLandings));
    }
} finally {
    restore_error_handler();
}

if ($failures === []) {
    echo 'v1 smoke: OK' . PHP_EOL;
    exit(0);
}

foreach ($failures as $f) {
    fwrite(STDERR, 'FAIL: ' . $f . PHP_EOL);
}
exit(1);
