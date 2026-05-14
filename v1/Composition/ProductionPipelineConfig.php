<?php

declare(strict_types=1);

namespace Throughline\V1\Composition;

use InvalidArgumentException;
use PDO;
use Throughline\V1\Contract\Enrollment\EnrollmentBinding;

/**
 * Immutable configuration value object describing which adapters and
 * inputs to wire into a {@see V1Pipeline}. The composition root
 * ({@see ProductionComposition}) consumes this object verbatim;
 * it performs no env reads, no file I/O, and no global state
 * lookup.
 *
 * Production callers — transport layers, job runners, CLI tools —
 * assemble this object from their own configuration sources and hand
 * it to `ProductionComposition::build()`.
 *
 * Validated fail-closed at construction. PDO driver mismatches and
 * malformed enrollment / integrity-key inputs throw
 * `\InvalidArgumentException` at the composition boundary, surfacing
 * caller-side misconfiguration immediately rather than deep inside
 * the adapter chain.
 */
final class ProductionPipelineConfig
{
    public readonly PDO $auditPdo;
    public readonly PDO $enrollmentPdo;
    public readonly PDO $landingPdo;
    public readonly PDO $sentinelPdo;

    /** @var list<EnrollmentBinding> */
    public readonly array $enrollmentBindings;

    /** @var array<string, string> */
    public readonly array $integrityKeysByTenant;

    /**
     * @param list<EnrollmentBinding>  $enrollmentBindings
     * @param array<string, string>    $integrityKeysByTenant tenant value → key material (>= 32 bytes)
     */
    public function __construct(
        PDO $auditPdo,
        PDO $enrollmentPdo,
        PDO $landingPdo,
        PDO $sentinelPdo,
        array $enrollmentBindings,
        array $integrityKeysByTenant,
    ) {
        foreach ([$auditPdo, $enrollmentPdo, $landingPdo, $sentinelPdo] as $pdo) {
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'pgsql') {
                throw new InvalidArgumentException('invalid_pdo_driver');
            }
        }

        foreach ($enrollmentBindings as $binding) {
            if (!($binding instanceof EnrollmentBinding)) {
                throw new InvalidArgumentException('invalid_enrollment_bindings');
            }
        }

        foreach ($integrityKeysByTenant as $tenant => $key) {
            if (!is_string($tenant) || $tenant === '' || !is_string($key) || strlen($key) < 32) {
                throw new InvalidArgumentException('invalid_integrity_keys');
            }
        }

        $this->auditPdo              = $auditPdo;
        $this->enrollmentPdo         = $enrollmentPdo;
        $this->landingPdo            = $landingPdo;
        $this->sentinelPdo           = $sentinelPdo;
        $this->enrollmentBindings    = array_values($enrollmentBindings);
        $this->integrityKeysByTenant = $integrityKeysByTenant;
    }
}
