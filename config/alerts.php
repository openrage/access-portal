<?php

/**
 * Alert system configuration.
 *
 * recipients   — Email addresses to notify when a new alert is generated.
 * dedup_hours  — Suppress duplicate alerts of the same type if an unacknowledged
 *                alert of that type was already created within this many hours.
 * rules        — One entry per alert type; set enabled=false to silence it.
 */
return [
    'recipients' => [
        'it@kansascrossingcasino.com',
    ],

    'dedup_hours' => 24,

    'rules' => [

        'ghost_access' => [
            'enabled'   => true,
            'threshold' => 1,
            'severity'  => 'critical',
            'label'     => 'Ghost Access Detected',
        ],

        'overdue_termination' => [
            'enabled'   => true,
            'threshold' => 1,
            'severity'  => 'critical',
            'label'     => 'Overdue Termination',
        ],

        'high_recon_drift' => [
            'enabled'       => true,
            'threshold_pct' => 10.0,
            'severity'      => 'warning',
            'label'         => 'High Reconciliation Drift',
        ],

        'never_started_new_hires' => [
            'enabled'   => true,
            'threshold' => 1,
            'severity'  => 'warning',
            'label'     => 'Never-Started New Hires Require Action',
        ],

        'high_manual_interventions' => [
            'enabled'     => false,
            'threshold'   => 10,
            'window_days' => 30,
            'severity'    => 'info',
            'label'       => 'High Manual Intervention Rate',
        ],

        'loa_access_not_suspended' => [
            'enabled'         => true,
            'threshold_hours' => 24,
            'severity'        => 'critical',
            'label'           => 'LOA Access Not Suspended',
        ],

        'loa_access_not_restored' => [
            'enabled'         => true,
            'threshold_hours' => 48,
            'severity'        => 'warning',
            'label'           => 'LOA Access Not Restored',
        ],

    ],
];
