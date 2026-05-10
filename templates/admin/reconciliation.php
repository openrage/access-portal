<?php include __DIR__ . '/../layout/header.php'; ?>

<?php
$connectorNames = [];
foreach ($connectors as $c) {
    $connectorNames[$c['key']] = $c['name'];
}

function recon_source_label(?string $key, array $names): string {
    if ($key === null || $key === '') return '—';
    return htmlspecialchars($names[$key] ?? ucwords(str_replace('_', ' ', $key)));
}

function recon_issue_badge(string $issue): string {
    $map = [
        'ghost'           => ['badge-danger',   'Ghost'],
        'no_import'       => ['badge-info',     'No Import'],
        'no_job_code'     => ['badge-purple',   'No Job Code'],
        'extra_access'    => ['badge-orange',   'Extra Access'],
        'missing_access'  => ['badge-warning',  'Missing Access'],
        'correct'         => ['badge-success',  'Correct'],
        'service_account' => ['badge-secondary', 'Service Account'],
    ];
    [$cls, $label] = $map[$issue] ?? ['badge-secondary', htmlspecialchars($issue)];
    return "<span class=\"badge {$cls}\">{$label}</span>";
}

function recon_row_style(array $result): string {
    $issues = $result['person_issues'] ?? json_decode($result['issues'] ?? '[]', true);
    if (in_array('ghost',           $issues)) return 'background:#fff5f5;';
    if (in_array('service_account', $issues)) return 'background:#f5f5f5;';
    if (in_array('no_job_code',     $issues)) return 'background:#fdf5ff;';
    if (in_array('no_import',       $issues)) return 'background:#f0f8ff;';
    if (in_array('extra_access',    $issues)
     || in_array('missing_access',  $issues)) return 'background:#fffbf0;';
    if (in_array('correct',         $issues)) return 'background:#f0fff4;';
    return '';
}

$activeSource = $filters['source_system'] ?? '';
$csrfToken    = htmlspecialchars(\App\Security\Session::csrfToken());
?>

<h2>Access Reconciliation</h2>

<!-- ── Run Reconciliation ─────────────────────────────────────────── -->
<div class="recon-run-bar">
    <form method="post" action="/admin/run-reconciliation" style="display:inline">
        <input type="hidden" name="csrf_token"    value="<?= $csrfToken ?>">
        <input type="hidden" name="source_system" value="">
        <button type="submit" class="btn btn-transfer">&#9654; Reconcile All</button>
    </form>

    <?php if (!empty($connectors)): ?>
        <span class="sep">or individually:</span>
        <?php foreach ($connectors as $connector): ?>
            <form method="post" action="/admin/run-reconciliation" style="display:inline">
                <input type="hidden" name="csrf_token"    value="<?= $csrfToken ?>">
                <input type="hidden" name="source_system" value="<?= htmlspecialchars($connector['key']) ?>">
                <button type="submit" class="btn btn-transfer"
                        style="background:#2a5a9e;font-size:0.9rem;padding:7px 14px;">
                    <?= htmlspecialchars($connector['name']) ?>
                </button>
            </form>
        <?php endforeach; ?>
    <?php endif; ?>

    <span class="sep">|</span>
    <form method="post" action="/admin/reconciliation/clear-all" style="display:inline" onsubmit="return clearAllResultsConfirm(this)">
        <input type="hidden" name="csrf_token"        value="<?= $csrfToken ?>">
        <input type="hidden" name="include_protected" value="0" id="clear-include-protected">
        <button type="submit" class="btn btn-secondary"
                style="background:#a02828;color:#fff;border-color:#7a1d1d;font-size:0.9rem;padding:7px 14px;"
                title="Wipe reconciliation_results and start fresh">
            &#128465; Clear All Results
        </button>
    </form>
</div>
<script>
function clearAllResultsConfirm(form) {
    // Two-step confirm: first asks whether to also nuke manual links +
    // service-account flags. Cancelling on the first prompt aborts;
    // declining on the second keeps protected rows.
    if (!confirm('Delete ALL auto-generated reconciliation rows?\n\n'
        + 'Manually linked rows and service-account flags are preserved by default.\n'
        + 'Press Cancel to abort.')) {
        return false;
    }
    const wipeAll = confirm('Also wipe manually-linked rows and service-account flags?\n\n'
        + 'OK   = full reset (operator overrides will be lost)\n'
        + 'Cancel = keep manual links and service-account flags');
    document.getElementById('clear-include-protected').value = wipeAll ? '1' : '0';
    return true;
}
</script>

<!-- ── Per-source summary cards ──────────────────────────────────── -->
<?php if (!empty($summary)): ?>
<div class="recon-summary-grid">
    <?php foreach ($summary as $row):
        $src = $row['source_system'] ?? '';
        if ($src === '') continue;
        $isActive  = ($activeSource === $src);
        $href      = '/admin/reconciliation?' . http_build_query(['source_system' => $src] + array_filter($filters, fn($k) => $k !== 'source_system', ARRAY_FILTER_USE_KEY));
        $clearHref = '/admin/reconciliation?' . http_build_query(array_filter($filters, fn($k) => $k !== 'source_system', ARRAY_FILTER_USE_KEY));
    ?>
    <a href="<?= $isActive ? htmlspecialchars($clearHref) : htmlspecialchars($href) ?>"
       class="recon-card <?= $isActive ? 'active' : '' ?>">
        <div class="recon-card-title">
            <?= recon_source_label($src, $connectorNames) ?>
            <?= $isActive ? ' <span class="badge badge-info" style="font-size:0.7rem">filtered</span>' : '' ?>
        </div>
        <div class="recon-card-total"><?= (int)$row['total'] ?></div>
        <div class="recon-card-stats">
            <span>Matched</span>       <span class="val"><?= (int)$row['matched'] ?></span>
            <span>Correct</span>       <span class="val green"><?= (int)$row['correct'] ?></span>
            <span>Access Issues</span> <span class="val yellow"><?= (int)$row['access_issues'] ?></span>
            <span>Ghost</span>         <span class="val red"><?= (int)$row['ghost'] ?></span>
            <?php if ((int)($row['manually_linked'] ?? 0) > 0): ?>
            <span>Manual Links</span>  <span class="val" style="color:#0d6efd"><?= (int)$row['manually_linked'] ?></span>
            <?php endif; ?>
            <?php if ((int)($row['service_accounts'] ?? 0) > 0): ?>
            <span>Service Accts</span> <span class="val" style="color:#6c757d"><?= (int)$row['service_accounts'] ?></span>
            <?php endif; ?>
        </div>
    </a>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ── Filters ───────────────────────────────────────────────────── -->
<div class="recon-filter-bar">
    <form method="get" action="/admin/reconciliation" style="display:contents">

        <div class="filter-group">
            <label for="f-search">Search</label>
            <input type="text" id="f-search" name="search"
                   value="<?= htmlspecialchars($filters['search'] ?? '') ?>"
                   placeholder="Name, external ID…">
        </div>

        <div class="filter-group">
            <label for="f-source">Source</label>
            <select id="f-source" name="source_system">
                <option value="">All sources</option>
                <?php foreach ($sourceSystems as $sys): ?>
                    <?php if ($sys === null || $sys === '') continue; ?>
                    <option value="<?= htmlspecialchars($sys) ?>"
                            <?= $activeSource === $sys ? 'selected' : '' ?>>
                        <?= recon_source_label($sys, $connectorNames) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-group">
            <label for="f-issues">Status</label>
            <select id="f-issues" name="issues">
                <option value="">All statuses</option>
                <option value="ghost"          <?= ($filters['issues'] ?? '') === 'ghost'          ? 'selected' : '' ?>>Ghost</option>
                <option value="no_import"      <?= ($filters['issues'] ?? '') === 'no_import'      ? 'selected' : '' ?>>No Import</option>
                <option value="no_job_code"    <?= ($filters['issues'] ?? '') === 'no_job_code'    ? 'selected' : '' ?>>No Job Code</option>
                <option value="extra_access"   <?= ($filters['issues'] ?? '') === 'extra_access'   ? 'selected' : '' ?>>Extra Access</option>
                <option value="missing_access" <?= ($filters['issues'] ?? '') === 'missing_access' ? 'selected' : '' ?>>Missing Access</option>
                <option value="correct"        <?= ($filters['issues'] ?? '') === 'correct'        ? 'selected' : '' ?>>Correct</option>
                <option value="service_account" <?= ($filters['issues'] ?? '') === 'service_account' ? 'selected' : '' ?>>Service Account</option>
            </select>
        </div>

        <div class="filter-group">
            <label for="f-conf">Min Confidence</label>
            <select id="f-conf" name="confidence_min">
                <option value="">Any</option>
                <option value="90" <?= ($filters['confidence_min'] ?? null) == 90 ? 'selected' : '' ?>>90%+ excellent</option>
                <option value="70" <?= ($filters['confidence_min'] ?? null) == 70 ? 'selected' : '' ?>>70%+ good</option>
                <option value="50" <?= ($filters['confidence_min'] ?? null) == 50 ? 'selected' : '' ?>>50%+ possible</option>
                <option value="30" <?= ($filters['confidence_min'] ?? null) == 30 ? 'selected' : '' ?>>30%+ weak</option>
                <option value="0"  <?= ($filters['confidence_min'] ?? null) == 0  ? 'selected' : '' ?>>0%+ unmatched</option>
            </select>
        </div>

        <div class="filter-group">
            <label>&nbsp;</label>
            <button type="submit" class="btn btn-transfer" style="padding:7px 18px;font-size:0.9rem;">
                Filter
            </button>
        </div>

        <?php if (array_filter($filters)): ?>
            <a href="/admin/reconciliation" class="recon-clear">&#10005; Clear</a>
        <?php endif; ?>
    </form>
</div>

<!-- ── Bulk action bar (hidden until rows are selected) ──────────── -->
<div id="bulk-bar" style="display:none;align-items:center;gap:12px;padding:10px 16px;
     background:#e8f0fe;border:1px solid #b3c6f7;border-radius:8px;margin-bottom:12px;">
    <span id="bulk-count" style="font-weight:600;color:#1a3a8f"></span>
    <button type="button" class="btn btn-transfer" style="font-size:0.9rem;padding:6px 14px"
            onclick="openBulkLinkModal()">
        &#128279; Link Selected to Person&hellip;
    </button>
    <button type="button" id="bulk-unlink-btn"
            style="display:none;font-size:0.9rem;padding:6px 14px;border:1px solid #f5c2c7;
                   background:#fff0f1;color:#842029;border-radius:6px;cursor:pointer"
            onclick="confirmBulkUnlink()">
        &#10006; Unlink Selected
    </button>
    <button type="button" id="bulk-mark-svc-btn"
            style="font-size:0.9rem;padding:6px 14px;border:1px solid #c8d8e8;
                   background:#f0f4f8;color:#445566;border-radius:6px;cursor:pointer"
            onclick="bulkSetSvcAcct(true)">
        &#128272; Mark as Service Account
    </button>
    <button type="button" id="bulk-unmark-svc-btn"
            style="display:none;font-size:0.9rem;padding:6px 14px;border:1px solid #c8d8e8;
                   background:#f0f4f8;color:#445566;border-radius:6px;cursor:pointer"
            onclick="bulkSetSvcAcct(false)">
        &#10007; Unmark Service Account
    </button>
    <button type="button" onclick="clearSelection()"
            style="background:none;border:none;color:#555;cursor:pointer;font-size:0.9rem;">
        &#10005; Clear selection
    </button>
</div>

<!-- ── Results table ─────────────────────────────────────────────── -->
<p style="color:#555;font-size:0.9rem;margin:0 0 8px 0;">
    Showing <strong><?= count($results) ?></strong> result<?= count($results) !== 1 ? 's' : '' ?>
</p>

<?php if (empty($results)): ?>
    <p class="text-muted" style="padding:30px;text-align:center;background:white;border-radius:8px;">
        No reconciliation results yet &mdash; click <strong>Reconcile All</strong> above to run.
    </p>
<?php else: ?>
<div class="table-wrapper">
    <table id="recon-table" class="data-table" data-table-id="reconciliation" style="min-width:1000px">
        <thead>
            <tr>
                <th style="width:36px" data-no-sort>
                    <input type="checkbox" id="select-all" title="Select all visible rows"
                           onchange="toggleAll(this.checked)">
                </th>
                <th style="width:110px">Source</th>
                <th style="width:110px">External ID</th>
                <th style="width:160px">Imported Name</th>
                <th style="width:90px">Badge</th>
                <th style="width:80px" data-sort-type="number">Conf.</th>
                <th style="width:160px">Status</th>
                <th style="width:180px">Linked Person</th>
                <th style="width:80px" data-no-sort>Link</th>
                <th data-no-sort>Details</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($results as $result):
            $issues     = json_decode($result['issues'] ?? '[]', true);
            $details    = json_decode($result['details'] ?? '{}', true);
            $source     = $result['source_system'] ?? '';
            $conf       = (int)$result['confidence_score'];
            $confColor  = $conf >= 90 ? '#155724' : ($conf >= 70 ? '#856404' : ($conf >= 50 ? '#0c5460' : ($conf >= 30 ? '#7d3000' : '#721c24')));
            $confBg     = $conf >= 90 ? '#d4edda' : ($conf >= 70 ? '#fff3cd' : ($conf >= 50 ? '#d1ecf1' : ($conf >= 30 ? '#fde5d4' : '#f8d7da')));
            $resultId   = (int)$result['result_id'];
            $linkStatus = $result['link_status'] ?? 'unlinked';

            // Person-level fields from the enrichment pass (always present after enrichment)
            $personIssues   = $result['person_issues']           ?? $issues;
            $personActual   = $result['person_actual_systems']   ?? ($details['actual_systems']   ?? []);
            $personExpected = $result['person_expected_systems'] ?? ($details['expected_systems'] ?? []);
            $personMissing  = $result['person_missing_systems']  ?? ($details['missing_systems']  ?? []);
            $personExtra    = $result['person_extra_systems']    ?? ($details['extra_systems']    ?? []);
            $statusReason   = $result['status_reason'] ?? null;

            // Show person-level union in Details only when it differs from this row's actual
            $rowActual         = $details['actual_systems'] ?? [];
            $showCombinedActual = $personActual !== $rowActual && !empty($personActual);

            // Effective linked person: manual takes priority over auto
            $effectivePersonId   = $result['linked_person_id'] ?? $result['person_id'] ?? null;
            $effectiveFirstName  = $result['linked_person_id'] ? ($result['linked_first_name']  ?? '') : ($result['first_name']  ?? '');
            $effectiveLastName   = $result['linked_person_id'] ? ($result['linked_last_name']   ?? '') : ($result['last_name']   ?? '');
            $effectiveStatus     = $result['linked_person_id'] ? ($result['linked_person_status'] ?? '') : ($result['person_status'] ?? '');
            $isSvcAcct           = (bool)($result['is_service_account'] ?? false);
        ?>
        <tr style="<?= recon_row_style($result) ?>" data-result-id="<?= $resultId ?>">

            <td style="text-align:center">
                <input type="checkbox" class="row-check" value="<?= $resultId ?>"
                       data-link-status="<?= htmlspecialchars($linkStatus) ?>"
                       data-is-svc-acct="<?= $isSvcAcct ? '1' : '0' ?>"
                       onchange="onRowCheck()">
            </td>

            <td style="font-size:0.82rem;font-family:monospace;color:#555">
                <?= recon_source_label($source, $connectorNames) ?>
            </td>

            <td style="font-size:0.88rem">
                <?= htmlspecialchars($result['external_id'] ?? '—') ?>
            </td>

            <td style="font-size:0.88rem">
                <?= htmlspecialchars($result['full_name'] ?? '') ?>
            </td>

            <td style="font-size:0.85rem;color:#555">
                <?= htmlspecialchars($result['badge_number'] ?? '') ?>
            </td>

            <td>
                <span class="badge" style="background:<?= $confBg ?>;color:<?= $confColor ?>">
                    <?= $conf ?>%
                </span>
            </td>

            <td id="status-cell-<?= $resultId ?>">
                <?php foreach ($personIssues as $issue): ?>
                    <?= recon_issue_badge($issue) ?>
                <?php endforeach; ?>
            </td>

            <!-- Linked person cell -->
            <td style="font-size:0.85rem" id="linked-cell-<?= $resultId ?>">
                <?php if ($effectivePersonId): ?>
                    <span class="linked-name">
                        <?= htmlspecialchars(trim($effectiveFirstName . ' ' . $effectiveLastName)) ?>
                    </span>
                    <?php if ($effectiveStatus === 'terminated'): ?>
                        <span class="badge badge-danger" style="font-size:0.7rem">terminated</span>
                    <?php endif; ?>
                    <?php if ($linkStatus === 'manual'): ?>
                        <span class="badge" style="font-size:0.68rem;background:#cfe2ff;color:#084298"
                              title="Linked by <?= htmlspecialchars($result['linked_by'] ?? '') ?>">manual</span>
                    <?php endif; ?>
                <?php else: ?>
                    <span style="color:#aaa">&mdash;</span>
                <?php endif; ?>
            </td>

            <!-- Action cell -->
            <?php
            // Mark Correct is offered only when:
            //   • a candidate person exists (engine-matched or manually linked)
            //   • the row is not already 'correct'
            //   • confidence is above the weak-match threshold (>30%)
            //   • the row isn't a service account (different remediation path)
            $isAlreadyCorrect = in_array('correct', $personIssues, true);
            $hasPersonRef     = $effectivePersonId !== null && $effectivePersonId > 0;
            $canMarkCorrect   = $hasPersonRef && !$isAlreadyCorrect && $conf > 30 && !$isSvcAcct;
            ?>
            <td style="white-space:nowrap" id="action-cell-<?= $resultId ?>">
                <?php if ($canMarkCorrect): ?>
                <button type="button"
                        class="btn-mark-correct"
                        data-result-id="<?= $resultId ?>"
                        onclick="markCorrect(this)"
                        style="font-size:0.8rem;padding:4px 10px;border:1px solid #198754;
                               background:#d1e7dd;color:#0a3622;border-radius:4px;cursor:pointer;
                               font-weight:600;display:block;margin-bottom:3px;">
                    &check; Mark Correct
                </button>
                <?php endif; ?>
                <button type="button"
                        class="btn-link-person"
                        data-result-id="<?= $resultId ?>"
                        data-import-name="<?= htmlspecialchars($result['full_name'] ?? $result['external_id'] ?? '') ?>"
                        onclick="openSingleLinkModal(this)"
                        style="font-size:0.8rem;padding:4px 8px;border:1px solid #b3c6f7;
                               background:#e8f0fe;color:#1a3a8f;border-radius:4px;cursor:pointer;">
                    &#128279; Link&hellip;
                </button>
                <?php if ($linkStatus === 'manual'): ?>
                <button type="button"
                        class="btn-unlink"
                        data-result-id="<?= $resultId ?>"
                        data-linked-name="<?= htmlspecialchars(trim($effectiveFirstName . ' ' . $effectiveLastName)) ?>"
                        onclick="confirmUnlinkSingle(this)"
                        style="font-size:0.8rem;padding:4px 8px;border:1px solid #f5c2c7;
                               background:#fff0f1;color:#842029;border-radius:4px;cursor:pointer;
                               margin-top:3px;display:block;">
                    &#10006; Unlink
                </button>
                <?php endif; ?>
                <?php if (!$isSvcAcct): ?>
                <button type="button"
                        class="btn-mark-svc"
                        data-result-id="<?= $resultId ?>"
                        onclick="setSvcAcct([<?= $resultId ?>], true)"
                        style="font-size:0.78rem;padding:3px 7px;border:1px solid #c8d8e8;
                               background:#f0f4f8;color:#445566;border-radius:4px;cursor:pointer;
                               margin-top:3px;display:block;">
                    &#128272; Svc Acct
                </button>
                <?php else: ?>
                <button type="button"
                        class="btn-unmark-svc"
                        data-result-id="<?= $resultId ?>"
                        onclick="setSvcAcct([<?= $resultId ?>], false)"
                        style="font-size:0.78rem;padding:3px 7px;border:1px solid #c8d8e8;
                               background:#f0f4f8;color:#445566;border-radius:4px;cursor:pointer;
                               margin-top:3px;display:block;">
                    &#10007; Unsvc
                </button>
                <?php endif; ?>
            </td>

            <td style="font-size:0.82rem;color:#555;line-height:1.7">
                <?php if ($statusReason !== null): ?>
                    <span style="display:inline-block;margin-bottom:4px;color:#5a5a5a;font-style:italic">
                        &#9432; <?= htmlspecialchars($statusReason) ?>
                    </span><br>
                <?php endif; ?>
                <?php if (!empty($details['match_signals']) && $conf > 0): ?>
                    <strong>Match:</strong>
                    <span style="color:#1a3a8f">
                        <?= htmlspecialchars(implode(' + ', $details['match_signals'])) ?>
                    </span>
                    = <?= $conf ?>%<br>
                <?php endif; ?>
                <?php if (!empty($details['job_codes'])): ?>
                    <strong>Job codes:</strong> <?= htmlspecialchars(implode(', ', $details['job_codes'])) ?><br>
                <?php endif; ?>
                <?php if (!empty($personExpected)): ?>
                    <strong>Expected:</strong> <?= htmlspecialchars(implode(', ', $personExpected)) ?><br>
                <?php endif; ?>
                <?php if (!empty($rowActual)): ?>
                    <strong>This import:</strong> <?= htmlspecialchars(implode(', ', $rowActual)) ?><br>
                <?php endif; ?>
                <?php if ($showCombinedActual): ?>
                    <strong>Combined:</strong>
                    <span style="color:#1a3a8f"><?= htmlspecialchars(implode(', ', $personActual)) ?></span><br>
                <?php endif; ?>
                <?php if (!empty($personMissing)): ?>
                    <strong style="color:#856404">Missing:</strong>
                    <?= htmlspecialchars(implode(', ', $personMissing)) ?><br>
                <?php endif; ?>
                <?php if (!empty($personExtra)): ?>
                    <strong style="color:#7d3000">Extra:</strong>
                    <?= htmlspecialchars(implode(', ', $personExtra)) ?><br>
                <?php endif; ?>
            </td>

        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<!-- ═══════════════════════════════════════════════════════════════ -->
<!-- Link-to-Person modal                                            -->
<!-- ═══════════════════════════════════════════════════════════════ -->
<div id="link-modal" style="display:none;position:fixed;inset:0;z-index:9000;
     background:rgba(0,0,0,0.45);align-items:center;justify-content:center;">
    <div style="background:#fff;border-radius:10px;width:520px;max-width:96vw;
                max-height:88vh;display:flex;flex-direction:column;box-shadow:0 8px 32px rgba(0,0,0,0.25);">

        <!-- Header -->
        <div style="padding:18px 20px 14px;border-bottom:1px solid #e5e7eb;display:flex;
                    align-items:center;justify-content:space-between;">
            <div>
                <div style="font-size:1.05rem;font-weight:700;color:#111">Link to Person</div>
                <div id="modal-subtitle" style="font-size:0.82rem;color:#666;margin-top:2px"></div>
            </div>
            <button onclick="closeModal()" style="background:none;border:none;font-size:1.3rem;
                    cursor:pointer;color:#888;line-height:1">&times;</button>
        </div>

        <!-- Search -->
        <div style="padding:14px 20px 10px;border-bottom:1px solid #f0f0f0">
            <input id="modal-search" type="text" placeholder="Search by name or badge number…"
                   style="width:100%;padding:9px 12px;border:1px solid #d1d5db;border-radius:6px;
                          font-size:0.95rem;box-sizing:border-box"
                   oninput="modalSearch(this.value)">
            <label style="display:flex;align-items:center;gap:7px;margin-top:9px;
                          font-size:0.85rem;color:#444;cursor:pointer;user-select:none">
                <input id="modal-hide-terminated" type="checkbox" checked
                       onchange="onHideTerminatedToggle()"
                       style="width:15px;height:15px;cursor:pointer">
                Hide terminated employees
            </label>
        </div>

        <!-- Results list -->
        <div id="modal-results" style="overflow-y:auto;flex:1;padding:8px 0;">
            <div style="padding:24px;text-align:center;color:#888;font-size:0.9rem">
                Type to search&hellip;
            </div>
        </div>

        <!-- Footer -->
        <div style="padding:12px 20px;border-top:1px solid #e5e7eb;display:flex;
                    justify-content:flex-end;gap:10px">
            <button onclick="closeModal()"
                    style="padding:7px 16px;border:1px solid #d1d5db;background:#f9fafb;
                           border-radius:6px;cursor:pointer">Cancel</button>
        </div>
    </div>
</div>

<style>
.modal-person-row {
    display:flex;align-items:center;gap:12px;padding:10px 20px;cursor:pointer;
    border-bottom:1px solid #f5f5f5;transition:background 0.12s;
}
.modal-person-row:hover { background:#f0f7ff; }
.modal-person-row .person-name { font-weight:600;font-size:0.92rem }
.modal-person-row .person-meta { font-size:0.8rem;color:#666 }
.modal-person-row .person-avatar {
    width:34px;height:34px;border-radius:50%;background:#d4e4fa;color:#1a3a8f;
    display:flex;align-items:center;justify-content:center;font-weight:700;font-size:0.85rem;
    flex-shrink:0;
}
</style>

<script>
// CSRF token — must be `let` because the server rotates it on every validated
// request and we sync the new value from each JSON response.
let CSRF = <?= json_encode(\App\Security\Session::csrfToken()) ?>;

/* ── State ─────────────────────────────────────────────────────── */
let modalMode   = 'single';   // 'single' | 'bulk'
let targetId    = null;       // result_id for single mode
let searchTimer = null;

/* ── Checkbox helpers ───────────────────────────────────────────── */
function getChecked() {
    return [...document.querySelectorAll('.row-check:checked')].map(c => parseInt(c.value));
}
function getCheckedManual() {
    return [...document.querySelectorAll('.row-check:checked')]
        .filter(c => c.dataset.linkStatus === 'manual')
        .map(c => parseInt(c.value));
}
function getCheckedSvcAcct() {
    return [...document.querySelectorAll('.row-check:checked')]
        .filter(c => c.dataset.isSvcAcct === '1')
        .map(c => parseInt(c.value));
}
function onRowCheck() {
    const checked       = getChecked();
    const manualChecked = getCheckedManual();
    const svcChecked    = getCheckedSvcAcct();
    const bar           = document.getElementById('bulk-bar');
    const countEl       = document.getElementById('bulk-count');
    const unlinkBtn     = document.getElementById('bulk-unlink-btn');
    const unmarkSvcBtn  = document.getElementById('bulk-unmark-svc-btn');

    bar.style.display        = checked.length > 0 ? 'flex' : 'none';
    countEl.textContent      = checked.length + ' row' + (checked.length !== 1 ? 's' : '') + ' selected';
    unlinkBtn.style.display  = manualChecked.length > 0 ? '' : 'none';
    unmarkSvcBtn.style.display = svcChecked.length > 0 ? '' : 'none';

    document.getElementById('select-all').checked =
        checked.length === document.querySelectorAll('.row-check').length;
}
function toggleAll(checked) {
    document.querySelectorAll('.row-check').forEach(c => { c.checked = checked; });
    onRowCheck();
}
function clearSelection() {
    document.querySelectorAll('.row-check').forEach(c => { c.checked = false; });
    document.getElementById('select-all').checked = false;
    document.getElementById('bulk-bar').style.display = 'none';
}

/* ── Modal open/close ──────────────────────────────────────────── */
function openSingleLinkModal(btn) {
    modalMode = 'single';
    targetId  = parseInt(btn.dataset.resultId);
    const name = btn.dataset.importName || ('Record #' + targetId);
    document.getElementById('modal-subtitle').textContent = 'Linking: ' + name;
    openModal();
}
function openBulkLinkModal() {
    const ids = getChecked();
    if (!ids.length) return;
    modalMode = 'bulk';
    targetId  = null;
    document.getElementById('modal-subtitle').textContent =
        'Linking ' + ids.length + ' selected record' + (ids.length !== 1 ? 's' : '');
    openModal();
}
function openModal() {
    document.getElementById('link-modal').style.display = 'flex';
    const input = document.getElementById('modal-search');
    input.value = '';
    fetchPeople('');
    setTimeout(() => input.focus(), 60);
}
function closeModal() {
    document.getElementById('link-modal').style.display = 'none';
}
document.getElementById('link-modal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

/* ── Person search inside modal ─────────────────────────────────── */
function modalSearch(q) {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => fetchPeople(q), 220);
}
function onHideTerminatedToggle() {
    // Re-run the current search using the new toggle value.
    fetchPeople(document.getElementById('modal-search').value);
}
function fetchPeople(q) {
    const list      = document.getElementById('modal-results');
    const hideTerm  = document.getElementById('modal-hide-terminated');
    const hideParam = (hideTerm && !hideTerm.checked) ? '0' : '1';
    list.innerHTML  = '<div style="padding:24px;text-align:center;color:#888;font-size:0.9rem">Searching&hellip;</div>';
    fetch('/admin/people/search?hide_terminated=' + hideParam + '&q=' + encodeURIComponent(q))
        .then(r => r.json())
        .then(people => renderPeopleList(people))
        .catch(() => {
            list.innerHTML = '<div style="padding:24px;color:#a00;text-align:center">Search failed — check console.</div>';
        });
}

// BUG FIX: person data is stored in data-* attributes, NOT in inline onclick arguments.
// Passing JSON.stringify() values directly inside onclick="..." breaks because
// JSON uses double-quotes which terminate the HTML attribute early.
function renderPeopleList(people) {
    const list = document.getElementById('modal-results');
    if (!people.length) {
        list.innerHTML = '<div style="padding:24px;text-align:center;color:#888;font-size:0.9rem">No people found.</div>';
        return;
    }
    list.innerHTML = people.map(p => {
        const initials = (p.first_name ? p.first_name[0] : '') + (p.last_name ? p.last_name[0] : '');
        const termBadge = p.status === 'terminated'
            ? '<span style="font-size:0.72rem;background:#f8d7da;color:#721c24;padding:1px 5px;border-radius:3px;margin-left:4px">terminated</span>'
            : '';
        // All person values go into data-* attributes (HTML-escaped by the browser).
        // The click handler reads them back via dataset — no quoting issues.
        return `<div class="modal-person-row"
                     data-person-id="${p.person_id}"
                     data-person-name="${esc(p.first_name + ' ' + p.last_name)}"
                     data-person-badge="${esc(p.badge_number)}"
                     data-person-status="${esc(p.status)}">
            <div class="person-avatar">${esc(initials)}</div>
            <div>
                <div class="person-name">${esc(p.first_name)} ${esc(p.last_name)}${termBadge}</div>
                <div class="person-meta">Badge: ${esc(p.badge_number)}</div>
            </div>
        </div>`;
    }).join('');
}

// Event delegation: one listener on the container, reads data-* from the clicked row.
document.getElementById('modal-results').addEventListener('click', function(e) {
    const row = e.target.closest('.modal-person-row');
    if (!row) return;
    const personId     = parseInt(row.dataset.personId, 10);
    const personName   = row.dataset.personName;
    const personBadge  = row.dataset.personBadge;
    const personStatus = row.dataset.personStatus;
    selectPerson(personId, personName, personBadge, personStatus);
});

function esc(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

/* ── Perform the link ──────────────────────────────────────────── */
function selectPerson(personId, personName, badge, personStatus) {
    closeModal();
    if (modalMode === 'single') {
        linkSingle(targetId, personId, personName, badge, personStatus);
    } else {
        linkBulk(getChecked(), personId, personName, personStatus);
    }
}

function linkSingle(resultId, personId, personName, badge, personStatus) {
    const body = new URLSearchParams({
        csrf_token: CSRF,
        result_id:  resultId,
        person_id:  personId,
    });
    fetch('/admin/reconciliation/link', { method: 'POST', body })
        .then(r => {
            if (!r.ok && r.status !== 200) {
                throw new Error('HTTP ' + r.status);
            }
            return r.json();
        })
        .then(data => {
            // BUG FIX: server rotates the CSRF token after each validated request.
            // Capture the new token from the response so subsequent calls don't fail.
            if (data.csrf_token) CSRF = data.csrf_token;
            if (data.ok) {
                updateLinkedCell(resultId, personName, badge, personStatus, true);
            } else {
                alert('Link failed: ' + (data.error ?? 'unknown error'));
            }
        })
        .catch(err => alert('Network error when linking: ' + err.message));
}

function linkBulk(resultIds, personId, personName, personStatus) {
    const body = new URLSearchParams({
        csrf_token: CSRF,
        person_id:  personId,
    });
    resultIds.forEach(id => body.append('result_ids[]', id));

    fetch('/admin/reconciliation/bulk-link', { method: 'POST', body })
        .then(r => {
            if (!r.ok && r.status !== 200) {
                throw new Error('HTTP ' + r.status);
            }
            return r.json();
        })
        .then(data => {
            if (data.csrf_token) CSRF = data.csrf_token;
            if (data.ok) {
                resultIds.forEach(id => updateLinkedCell(id, personName, null, personStatus, true));
                clearSelection();
                showToast('Linked ' + data.linked + ' record' + (data.linked !== 1 ? 's' : '') + ' to ' + personName);
            } else {
                alert('Bulk link failed: ' + (data.error ?? 'unknown error'));
            }
        })
        .catch(err => alert('Network error during bulk link: ' + err.message));
}

/* ── DOM helpers ────────────────────────────────────────────────── */
function updateLinkedCell(resultId, personName, badge, personStatus, isManual) {
    const cell = document.getElementById('linked-cell-' + resultId);
    if (!cell) return;
    let html = '<span class="linked-name">' + esc(personName) + '</span>';
    if (personStatus === 'terminated') {
        html += ' <span class="badge badge-danger" style="font-size:0.7rem">terminated</span>';
    }
    if (isManual) {
        html += ' <span class="badge" style="font-size:0.68rem;background:#cfe2ff;color:#084298">manual</span>';
    }
    cell.innerHTML = html;
}

function showToast(msg, color) {
    const t = document.createElement('div');
    t.textContent = msg;
    Object.assign(t.style, {
        position:'fixed', bottom:'24px', left:'50%', transform:'translateX(-50%)',
        background: color || '#1a3a8f', color:'#fff', padding:'10px 22px', borderRadius:'8px',
        fontSize:'0.92rem', zIndex:'9999', boxShadow:'0 4px 16px rgba(0,0,0,0.2)',
        transition:'opacity 0.4s',
    });
    document.body.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; setTimeout(() => t.remove(), 400); }, 3000);
}

/* ── Unlink ─────────────────────────────────────────────────────── */
function confirmUnlinkSingle(btn) {
    const resultId   = parseInt(btn.dataset.resultId, 10);
    const linkedName = btn.dataset.linkedName || 'this person';
    if (!confirm('Remove the manual link to ' + linkedName + '?\n\nThe row will be available for relinking.')) {
        return;
    }
    doUnlink([resultId]);
}

function confirmBulkUnlink() {
    const ids = getCheckedManual();
    if (!ids.length) return;
    if (!confirm('Remove manual links from ' + ids.length + ' row' + (ids.length !== 1 ? 's' : '') + '?\n\nThose rows will be available for relinking.')) {
        return;
    }
    doUnlink(ids);
}

function doUnlink(resultIds) {
    const body = new URLSearchParams({ csrf_token: CSRF });
    resultIds.forEach(id => body.append('result_ids[]', id));

    fetch('/admin/reconciliation/unlink', { method: 'POST', body })
        .then(r => r.json())
        .then(data => {
            if (data.csrf_token) CSRF = data.csrf_token;
            if (!data.ok) {
                alert('Unlink failed: ' + (data.error ?? 'unknown error'));
                return;
            }
            resultIds.forEach(id => markRowAsUnlinked(id));
            clearSelection();
            showToast(
                data.unlinked + ' link' + (data.unlinked !== 1 ? 's' : '') + ' removed',
                '#6c3a00'
            );
        })
        .catch(err => alert('Network error during unlink: ' + err.message));
}

/* ── Service Account marking ────────────────────────────────────── */
function setSvcAcct(resultIds, flag) {
    const body = new URLSearchParams({ csrf_token: CSRF, is_service_account: flag ? '1' : '0' });
    resultIds.forEach(id => body.append('result_ids[]', id));

    fetch('/admin/reconciliation/set-service-account', { method: 'POST', body })
        .then(r => r.json())
        .then(data => {
            if (data.csrf_token) CSRF = data.csrf_token;
            if (!data.ok) {
                alert('Failed: ' + (data.error ?? 'unknown error'));
                return;
            }
            resultIds.forEach(id => updateSvcAcctRow(id, flag));
            if (resultIds.length > 1) {
                clearSelection();
                showToast(data.count + ' row' + (data.count !== 1 ? 's' : '') + (flag ? ' marked as service account' : ' unmarked'));
            }
        })
        .catch(err => alert('Network error: ' + err.message));
}

function bulkSetSvcAcct(flag) {
    const ids = flag
        ? getChecked().filter(id => {
            const cb = document.querySelector('.row-check[value="' + id + '"]');
            return cb && cb.dataset.isSvcAcct !== '1';
        })
        : getCheckedSvcAcct();
    if (!ids.length) return;
    setSvcAcct(ids, flag);
}

function updateSvcAcctRow(resultId, isSvcAcct) {
    // Status badge
    const statusCell = document.getElementById('status-cell-' + resultId);
    if (statusCell) {
        if (isSvcAcct) {
            statusCell.innerHTML = '<span class="badge badge-secondary">Service Account</span>';
        } else {
            statusCell.innerHTML = '<span class="badge badge-danger">Ghost</span>';
        }
    }

    // Row background
    const row = document.querySelector('tr[data-result-id="' + resultId + '"]');
    if (row) {
        row.style.background = isSvcAcct ? '#f5f5f5' : '#fff5f5';
    }

    // Action cell: swap mark/unmark button
    const actionCell = document.getElementById('action-cell-' + resultId);
    if (actionCell) {
        const markBtn   = actionCell.querySelector('.btn-mark-svc');
        const unmarkBtn = actionCell.querySelector('.btn-unmark-svc');
        if (isSvcAcct) {
            if (markBtn) {
                markBtn.className    = 'btn-unmark-svc';
                markBtn.textContent  = '✗ Unsvc';
                markBtn.onclick      = () => setSvcAcct([resultId], false);
            }
        } else {
            if (unmarkBtn) {
                unmarkBtn.className   = 'btn-mark-svc';
                unmarkBtn.textContent = '🔒 Svc Acct';
                unmarkBtn.onclick     = () => setSvcAcct([resultId], true);
            }
        }
    }

    // Checkbox data attribute
    const cb = document.querySelector('.row-check[value="' + resultId + '"]');
    if (cb) cb.dataset.isSvcAcct = isSvcAcct ? '1' : '0';
}

/* ── Mark Correct (one-click confirm of an auto match) ──────────── */
function markCorrect(btn) {
    const resultId = parseInt(btn.dataset.resultId, 10);
    if (!resultId) return;

    btn.disabled    = true;
    btn.textContent = '… marking';

    const body = new URLSearchParams({ csrf_token: CSRF, result_id: resultId });
    fetch('/admin/reconciliation/mark-correct', { method: 'POST', body })
        .then(r => r.json())
        .then(data => {
            if (data.csrf_token) CSRF = data.csrf_token;
            if (!data.ok) {
                alert('Mark Correct failed: ' + (data.error || 'unknown error'));
                btn.disabled    = false;
                btn.innerHTML   = '&check; Mark Correct';
                return;
            }
            applyMarkCorrectUI(resultId, data.person_name, data.badge, data.status);
            showToast('Marked as Correct'
                + (data.person_name ? ' — ' + data.person_name : ''),
                '#0a3622');
        })
        .catch(err => {
            alert('Network error: ' + err.message);
            btn.disabled    = false;
            btn.innerHTML   = '&check; Mark Correct';
        });
}

function applyMarkCorrectUI(resultId, personName, badge, personStatus) {
    // Status cell → single "Correct" badge
    const statusCell = document.getElementById('status-cell-' + resultId);
    if (statusCell) {
        statusCell.innerHTML = '<span class="badge badge-success">Correct</span>';
    }
    // Linked-person cell → manual + (badge if terminated, just in case)
    if (personName) updateLinkedCell(resultId, personName, badge, personStatus, true);

    // Action cell → drop the Mark Correct button (no-op now); ensure
    // an Unlink button exists so the action can still be reverted.
    const actionCell = document.getElementById('action-cell-' + resultId);
    if (actionCell) {
        const mc = actionCell.querySelector('.btn-mark-correct');
        if (mc) mc.remove();
        if (!actionCell.querySelector('.btn-unlink')) {
            const link = actionCell.querySelector('.btn-link-person');
            const unlink = document.createElement('button');
            unlink.type      = 'button';
            unlink.className = 'btn-unlink';
            unlink.dataset.resultId  = resultId;
            unlink.dataset.linkedName = personName || 'this person';
            unlink.onclick   = () => confirmUnlinkSingle(unlink);
            unlink.style.cssText = 'font-size:0.8rem;padding:4px 8px;border:1px solid #f5c2c7;'
                + 'background:#fff0f1;color:#842029;border-radius:4px;cursor:pointer;'
                + 'margin-top:3px;display:block;';
            unlink.innerHTML = '&#10006; Unlink';
            (link ? link : actionCell).insertAdjacentElement(link ? 'afterend' : 'afterbegin', unlink);
        }
    }

    // Row tint → subtle green
    const row = document.querySelector('tr[data-result-id="' + resultId + '"]');
    if (row) row.style.background = '#f0fff4';

    // Checkbox link-status data attr
    const cb = document.querySelector('.row-check[value="' + resultId + '"]');
    if (cb) cb.dataset.linkStatus = 'manual';
}

function markRowAsUnlinked(resultId) {
    // Clear the linked-person cell
    const cell = document.getElementById('linked-cell-' + resultId);
    if (cell) cell.innerHTML = '<span style="color:#aaa">&mdash;</span>';

    // Remove the Unlink button from the action cell
    const row = document.querySelector('tr[data-result-id="' + resultId + '"]');
    if (row) {
        const unlinkBtn = row.querySelector('.btn-unlink');
        if (unlinkBtn) unlinkBtn.remove();

        // Update the checkbox's data-link-status so bulk bar logic stays accurate
        const cb = row.querySelector('.row-check');
        if (cb) cb.dataset.linkStatus = 'unlinked';
    }
}
</script>

<?php include __DIR__ . '/../layout/footer.php'; ?>
