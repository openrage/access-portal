<?php

declare(strict_types=1);

namespace Throughline\V1\Verify;

use ReflectionClass;
use ReflectionMethod;
use Throughline\V1\Audit\BoundaryAuditVocabulary;
use Throughline\V1\Contract\Sdc\Envelope;
use Throughline\V1\Handoff\HandoffReceiver;
use Throughline\V1\Ingress\IngressVerifier;
use Throughline\V1\Landing\LandingCoordinator;
use Throughline\V1\Pipeline\V1Pipeline;

/**
 * Static, reflection + filesystem-only verifier of v1 structural
 * properties. No instantiation of v1 production classes; no behavior
 * exercised; no I/O outside /v1/.
 *
 * Run via /v1/verify/run.php. Exits 0 on clean run, prints one
 * `FAIL: <reason>` line per violation and exits 1 otherwise.
 *
 * Each check returns an array of short failure strings. The harness
 * never short-circuits — it runs all checks and returns the full
 * list.
 */
final class StructuralChecks
{
    public function run(): array
    {
        $failures = [];
        foreach ([
            'checkA_noPilotReferences',
            'checkB_namespacePrefix',
            'checkC_agentLiteralSingularity',
            'checkD_vocabularyClosed',
            'checkE_auditEmissionConstants',
            'checkF_throwSitesNonEmptyReason',
            'checkG_noWritebackShape',
            'checkH_pipelineStraightLine',
            'checkI_manifestVsDisk',
        ] as $method) {
            $failures = array_merge($failures, $this->{$method}());
        }
        return $failures;
    }

    // ===== helpers =====

    private function v1Root(): string
    {
        return realpath(__DIR__ . '/..');
    }

    private function repoRoot(): string
    {
        return realpath($this->v1Root() . '/..');
    }

    private function rel(string $path): string
    {
        $base = $this->repoRoot();
        $abs  = realpath($path) ?: $path;
        if (str_starts_with($abs, $base . DIRECTORY_SEPARATOR)) {
            return ltrim(substr($abs, strlen($base)), DIRECTORY_SEPARATOR);
        }
        return $abs;
    }

    /** @return list<string> */
    private function phpFilesUnderV1(): array
    {
        $root = $this->v1Root();
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($it as $f) {
            if ($f->isFile() && substr($f->getFilename(), -4) === '.php') {
                $files[] = $f->getPathname();
            }
        }
        sort($files);
        return $files;
    }

    private function isHarnessFile(string $path): bool
    {
        $harness = realpath(__DIR__);
        return str_starts_with($path, $harness . DIRECTORY_SEPARATOR)
            || $path === $harness;
    }

    private function stripComments(string $source): string
    {
        $source = preg_replace('!/\*.*?\*/!s', '', $source);
        $source = preg_replace('!(^|[^:])//[^\n]*!', '$1', $source);
        return $source;
    }

    /** @return list<list<string>> Each call is the list of trimmed argument expressions. */
    private function parseCallArgs(string $source, string $marker): array
    {
        $calls = [];
        $len   = strlen($source);
        $pos   = 0;
        $mlen  = strlen($marker);
        while ($pos < $len) {
            $p = strpos($source, $marker, $pos);
            if ($p === false) {
                break;
            }
            $start = $p + $mlen;
            $depth = 1;
            $args  = [''];
            $i     = $start;
            while ($i < $len && $depth > 0) {
                $c = $source[$i];
                if ($c === '(') {
                    $depth++;
                    $args[count($args) - 1] .= $c;
                } elseif ($c === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                    $args[count($args) - 1] .= $c;
                } elseif ($c === ',' && $depth === 1) {
                    $args[] = '';
                } else {
                    $args[count($args) - 1] .= $c;
                }
                $i++;
            }
            $args = array_map('trim', $args);
            if (end($args) === '') {
                array_pop($args);
            }
            $calls[] = $args;
            $pos = $i + 1;
        }
        return $calls;
    }

    // ===== CHECK A: no pilot references =====

    private function checkA_noPilotReferences(): array
    {
        $failures = [];
        $forbidden = [
            'src/', 'modules/', 'core/', 'templates/', 'public/',
            'migrations/', 'bin/', 'config/',
            'require __DIR__', 'include __DIR__',
        ];
        foreach ($this->phpFilesUnderV1() as $file) {
            // The harness directory inspects code by name and naturally
            // contains pattern strings; exempt it.
            if ($this->isHarnessFile($file)) {
                continue;
            }
            $stripped = $this->stripComments(file_get_contents($file));
            foreach ($forbidden as $sub) {
                if (str_contains($stripped, $sub)) {
                    $failures[] = sprintf(
                        "CHECK A: %s contains forbidden pilot reference '%s'.",
                        $this->rel($file),
                        $sub,
                    );
                }
            }
        }
        return $failures;
    }

    // ===== CHECK B: namespace prefix =====

    private function checkB_namespacePrefix(): array
    {
        $failures = [];
        $expectedPrefix = 'Throughline\\V1\\';
        foreach ($this->phpFilesUnderV1() as $file) {
            $src = file_get_contents($file);
            if (preg_match('/^\s*namespace\s+([^;]+);/m', $src, $m)) {
                $ns = trim($m[1]);
                $ok = str_starts_with($ns, $expectedPrefix)
                    || $ns === rtrim($expectedPrefix, '\\');
                if (!$ok) {
                    $failures[] = sprintf(
                        "CHECK B: %s declares namespace '%s'; expected prefix '%s'.",
                        $this->rel($file),
                        $ns,
                        $expectedPrefix,
                    );
                }
            } else {
                $failures[] = sprintf(
                    "CHECK B: %s declares no namespace; expected prefix '%s'.",
                    $this->rel($file),
                    $expectedPrefix,
                );
            }
        }
        return $failures;
    }

    // ===== CHECK C: Agent literal singularity =====

    private function checkC_agentLiteralSingularity(): array
    {
        $failures = [];
        $invariantsPath = $this->v1Root() . '/INVARIANTS.md';
        $invariants = @file_get_contents($invariantsPath);
        if ($invariants === false) {
            $failures[] = "CHECK C: cannot read /v1/INVARIANTS.md to discover canonical Agent-literal site.";
            return $failures;
        }
        if (!preg_match('/Envelope::PRINCIPAL_CLASS_AGENT/', $invariants)) {
            $failures[] = "CHECK C: INVARIANTS.md does not name 'Envelope::PRINCIPAL_CLASS_AGENT' as the canonical Agent-literal site.";
            return $failures;
        }
        $agentValue = Envelope::PRINCIPAL_CLASS_AGENT;

        // Count public-const declarations with a STRING-LITERAL RHS matching
        // the Agent value. Aliased constants of the form
        // `public const FOO = Envelope::PRINCIPAL_CLASS_AGENT;` do NOT match
        // this pattern and are intentionally tolerated as references.
        $patternSingle = '/public\s+const\s+\w+\s*=\s*\'' . preg_quote($agentValue, '/') . '\'\s*;/';
        $patternDouble = '/public\s+const\s+\w+\s*=\s*"' . preg_quote($agentValue, '/') . '"\s*;/';

        $sites = [];
        foreach ($this->phpFilesUnderV1() as $file) {
            $src = file_get_contents($file);
            if (preg_match_all($patternSingle, $src) > 0
                || preg_match_all($patternDouble, $src) > 0) {
                $sites[] = $this->rel($file);
            }
        }
        if (count($sites) === 0) {
            $failures[] = sprintf(
                "CHECK C: no public constant in v1 declares the Agent literal '%s' with a string-literal RHS.",
                $agentValue,
            );
        } elseif (count($sites) > 1) {
            $failures[] = sprintf(
                "CHECK C: Agent literal '%s' is declared as a string literal in %d places: %s. Only ONE canonical literal site is permitted; aliases must use 'Envelope::PRINCIPAL_CLASS_AGENT' (constant-reference RHS).",
                $agentValue,
                count($sites),
                implode(', ', $sites),
            );
        }
        return $failures;
    }

    // ===== CHECK D: BoundaryAuditVocabulary closed and coherent with docs =====

    private function checkD_vocabularyClosed(): array
    {
        $failures = [];

        $rc = new ReflectionClass(BoundaryAuditVocabulary::class);
        $actual = [];
        foreach ($rc->getReflectionConstants() as $c) {
            if ($c->isPublic()) {
                $actual[] = $c->getName();
            }
        }
        sort($actual);

        // Match ONLY the `BoundaryAuditVocabulary::IDENT` form. Bare
        // backtick-quoted identifiers like `REASON_*` would falsely
        // capture exception-class reason constants
        // (HandoffRejected::REASON_*, LandingRejected::REASON_*, etc.)
        // as if they were vocabulary members of BoundaryAuditVocabulary.
        $documented = [];
        $regex = '/BoundaryAuditVocabulary::([A-Z][A-Z0-9_]*)/';
        foreach (['/INVARIANTS.md', '/README.md'] as $rel) {
            $path = $this->v1Root() . $rel;
            $content = @file_get_contents($path);
            if ($content === false) {
                continue;
            }
            if (preg_match_all($regex, $content, $m)) {
                foreach ($m[1] as $name) {
                    $documented[$name] = true;
                }
            }
        }
        $documented = array_keys($documented);
        sort($documented);

        foreach (array_diff($actual, $documented) as $name) {
            $failures[] = sprintf(
                "CHECK D: BoundaryAuditVocabulary::%s is defined but not referenced in /v1/INVARIANTS.md or /v1/README.md (vocabulary drift).",
                $name,
            );
        }
        foreach (array_diff($documented, $actual) as $name) {
            $failures[] = sprintf(
                "CHECK D: BoundaryAuditVocabulary::%s is referenced in /v1/INVARIANTS.md or /v1/README.md but not defined in the class (vocabulary drift).",
                $name,
            );
        }

        return $failures;
    }

    // ===== CHECK E: audit emission sites use vocabulary constants =====

    private function checkE_auditEmissionConstants(): array
    {
        $failures = [];
        $classes = [IngressVerifier::class, HandoffReceiver::class, LandingCoordinator::class];
        foreach ($classes as $class) {
            $rc   = new ReflectionClass($class);
            $file = $rc->getFileName();
            if ($file === false) {
                $failures[] = sprintf("CHECK E: cannot locate source file for %s.", $class);
                continue;
            }
            $src   = $this->stripComments(file_get_contents($file));
            $calls = array_merge(
                $this->parseCallArgs($src, 'new BoundaryAuditRecord('),
                $this->parseCallArgs($src, 'new \\Throughline\\V1\\Audit\\BoundaryAuditRecord('),
            );
            foreach ($calls as $i => $args) {
                $idx = $i + 1;
                if (count($args) < 6) {
                    $failures[] = sprintf(
                        "CHECK E: %s BoundaryAuditRecord call #%d has fewer than 6 args; cannot verify constants.",
                        $this->rel($file), $idx,
                    );
                    continue;
                }
                [$tenant, $boundary, $principal, $identity, $outcome, $reason] = [
                    $args[0], $args[1], $args[2], $args[3], $args[4], $args[5],
                ];
                if (!$this->isVocabularyConstant($boundary)) {
                    $failures[] = sprintf(
                        "CHECK E: %s BoundaryAuditRecord call #%d boundary slot is not a BoundaryAuditVocabulary constant: %s",
                        $this->rel($file), $idx, $boundary,
                    );
                }
                if (!$this->isVocabularyConstant($outcome)) {
                    $failures[] = sprintf(
                        "CHECK E: %s BoundaryAuditRecord call #%d outcome slot is not a BoundaryAuditVocabulary constant: %s",
                        $this->rel($file), $idx, $outcome,
                    );
                }
                if (str_contains($outcome, 'OUTCOME_ACCEPTED')) {
                    if (!$this->isVocabularyConstant($reason)
                        || !str_contains($reason, 'REASON_CLEAN_ACCEPTANCE')) {
                        $failures[] = sprintf(
                            "CHECK E: %s BoundaryAuditRecord call #%d outcome=ACCEPTED but reason is not BoundaryAuditVocabulary::REASON_CLEAN_ACCEPTANCE: %s",
                            $this->rel($file), $idx, $reason,
                        );
                    }
                }
            }
        }
        return $failures;
    }

    private function isVocabularyConstant(string $expr): bool
    {
        $expr = trim($expr);
        return (bool) preg_match('/^BoundaryAuditVocabulary::[A-Z][A-Z0-9_]*$/', $expr)
            || (bool) preg_match('/^\\\\?Throughline\\\\V1\\\\Audit\\\\BoundaryAuditVocabulary::[A-Z][A-Z0-9_]*$/', $expr);
    }

    // ===== CHECK F: throw-site reason codes are non-empty literals or class constants =====

    private function checkF_throwSitesNonEmptyReason(): array
    {
        $failures = [];
        $exceptions = [
            'IngressRejected',
            'HandoffRejected',
            'LandingRejected',
            'EnvelopeRejected',
            'EnrollmentBindingNotFound',
        ];
        foreach ($this->phpFilesUnderV1() as $file) {
            if ($this->isHarnessFile($file)) {
                continue;
            }
            $src = $this->stripComments(file_get_contents($file));
            foreach ($exceptions as $ex) {
                $calls = $this->parseCallArgs($src, 'throw new ' . $ex . '(');
                foreach ($calls as $args) {
                    $reason = trim($args[0] ?? '');
                    if ($reason === '') {
                        $failures[] = sprintf(
                            "CHECK F: %s contains 'throw new %s()' with empty reason code.",
                            $this->rel($file), $ex,
                        );
                    } elseif (!$this->isValidReasonExpression($reason)) {
                        $failures[] = sprintf(
                            "CHECK F: %s contains 'throw new %s(%s)' — reason is not a non-empty string literal or class constant.",
                            $this->rel($file), $ex, $reason,
                        );
                    }
                }
            }
        }
        return $failures;
    }

    private function isValidReasonExpression(string $expr): bool
    {
        // Non-empty single- or double-quoted string literal.
        if (preg_match("/^'[^'\\\\]+'$/", $expr)) {
            return true;
        }
        if (preg_match('/^"[^"\\\\]+"$/', $expr)) {
            return true;
        }
        // Class-constant access: optionally-namespaced TypeName::CONSTANT_NAME.
        if (preg_match('/^(?:\\\\?[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*)::[A-Z][A-Z0-9_]*$/', $expr)) {
            return true;
        }
        return false;
    }

    // ===== CHECK G: no source-system writeback shape =====

    private function checkG_noWritebackShape(): array
    {
        $failures = [];

        // PHP-method-call writeback shapes. Forbidden everywhere
        // under /v1/. The earlier '->write(' / '->land(' exclusions
        // (see prior comment history of this method) remain: those
        // tokens belong to v1-internal interfaces (BoundaryAuditWriter,
        // EnvelopeLander) and appear at every audit emission site /
        // landing coordinator — they are not source-system writeback.
        $phpMethodPatterns = ['->save(', '->persist('];

        // SQL-statement writeback shapes. Forbidden everywhere under
        // /v1/ EXCEPT inside /v1/adapter/Storage/ — SQL is the
        // substrate's wire format for persistent
        // TenantPartitionedStorage adapters, and that directory is
        // the ONLY place SQL legitimately lives in v1. The exemption
        // is path-based, not content-based: a reviewer asks "where
        // does SQL live in v1?" and the answer is "only in
        // /v1/adapter/Storage/." Per v1-foundation-scope §1 and
        // product-boundaries.md, that SQL is a write to a
        // tenant-scoped substrate, NOT writeback toward a source
        // system.
        $sqlStatementPatterns = ['INSERT INTO', 'UPDATE ', 'DELETE FROM'];

        $storageExemptPath = '/v1/Adapter/Storage/';

        foreach ($this->phpFilesUnderV1() as $file) {
            if ($this->isHarnessFile($file)) {
                continue;
            }
            $src = $this->stripComments(file_get_contents($file));

            // PHP-method-call patterns: enforced everywhere under /v1/.
            foreach ($phpMethodPatterns as $p) {
                if (stripos($src, $p) !== false) {
                    $failures[] = sprintf(
                        "CHECK G: %s contains PHP writeback-shape substring '%s'.",
                        $this->rel($file), $p,
                    );
                }
            }

            // SQL-statement patterns: enforced everywhere EXCEPT the
            // path-based storage-adapter exemption. Normalize path
            // separators so the substring match works regardless of
            // platform.
            $normalizedPath = str_replace(DIRECTORY_SEPARATOR, '/', $file);
            if (str_contains($normalizedPath, $storageExemptPath)) {
                continue;
            }
            foreach ($sqlStatementPatterns as $p) {
                if (stripos($src, $p) !== false) {
                    $failures[] = sprintf(
                        "CHECK G: %s contains SQL-statement substring '%s' outside /v1/Adapter/Storage/.",
                        $this->rel($file), $p,
                    );
                }
            }
        }
        return $failures;
    }

    // ===== CHECK H: V1Pipeline is straight-line =====

    private function checkH_pipelineStraightLine(): array
    {
        $failures = [];
        $rc   = new ReflectionClass(V1Pipeline::class);
        $file = $rc->getFileName();
        if ($file === false) {
            $failures[] = "CHECK H: cannot locate source file for V1Pipeline.";
            return $failures;
        }
        $src      = file_get_contents($file);
        $stripped = $this->stripComments($src);

        if (preg_match('/\btry\s*\{/', $stripped)) {
            $failures[] = sprintf("CHECK H: %s contains a 'try { ... }' block.", $this->rel($file));
        }
        if (preg_match('/\bcatch\s*\(/', $stripped)) {
            $failures[] = sprintf("CHECK H: %s contains a 'catch (...)' clause.", $this->rel($file));
        }
        if (preg_match('/\bif\s*\(/', $stripped)) {
            $failures[] = sprintf("CHECK H: %s contains an 'if (...)' statement.", $this->rel($file));
        }

        $publicMethods = [];
        foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->getName() === '__construct') {
                continue;
            }
            $publicMethods[] = $m->getName();
        }
        if (count($publicMethods) !== 1 || $publicMethods[0] !== 'process') {
            $failures[] = sprintf(
                "CHECK H: %s public method set is %s; expected exactly ['process'].",
                $this->rel($file),
                json_encode($publicMethods),
            );
        }

        if ($rc->hasMethod('process')) {
            $rm    = $rc->getMethod('process');
            $lines = file($file) ?: [];
            $body  = implode(
                '',
                array_slice($lines, $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1),
            );
            $bodyStripped = $this->stripComments($body);
            $expected     = [
                'ingressVerifier->verify(',
                'handoffProducer->produce(',
                'handoffReceiver->receive(',
                'landingCoordinator->coordinate(',
            ];
            $lastPos = -1;
            foreach ($expected as $needle) {
                $pos = strpos($bodyStripped, $needle);
                if ($pos === false) {
                    $failures[] = sprintf(
                        "CHECK H: %s::process() does not contain expected call '%s'.",
                        $this->rel($file), $needle,
                    );
                } elseif ($pos <= $lastPos) {
                    $failures[] = sprintf(
                        "CHECK H: %s::process() call '%s' is out of expected order.",
                        $this->rel($file), $needle,
                    );
                } else {
                    $lastPos = $pos;
                }
            }
        }

        return $failures;
    }

    // ===== CHECK I: manifest-vs-disk consistency =====

    /**
     * Check I — manifest-vs-disk consistency.
     *
     * Reads PRODUCTION_MANIFEST.php and asserts that every manifest entry
     * exists on disk, and that every v1 production .php file on disk
     * (excluding harness files and per-directory README.md) appears in
     * the manifest. Drift in either direction is a hard failure.
     *
     * This closes the failure mode where the harness reported green while
     * referenced classes were missing on disk (Steps 58/59, 70/71).
     */
    private function checkI_manifestVsDisk(): array
    {
        $failures = [];
        $manifest = require __DIR__ . '/PRODUCTION_MANIFEST.php';
        $repoRoot = $this->repoRoot();

        // Direction 1: every manifest entry must exist on disk.
        foreach ($manifest as $relativePath) {
            if (!is_file($repoRoot . DIRECTORY_SEPARATOR . $relativePath)) {
                $failures[] = sprintf(
                    'Check I: manifest entry missing on disk: %s',
                    $relativePath,
                );
            }
        }

        // Direction 2: every v1 production .php file on disk must be listed
        // in the manifest. Harness files (under this dir) are out of scope.
        $manifestSet = array_flip($manifest);
        foreach ($this->phpFilesUnderV1() as $absPath) {
            if ($this->isHarnessFile($absPath)) {
                continue;
            }
            $relativePath = $this->rel($absPath);
            // Normalize directory separators to forward slashes so paths
            // compare equal regardless of platform.
            $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);
            if (!isset($manifestSet[$relativePath])) {
                $failures[] = sprintf(
                    'Check I: file present on disk but not in manifest: %s',
                    $relativePath,
                );
            }
        }

        return $failures;
    }
}
