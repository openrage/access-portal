<?php
/**
 * Compliance timing configuration.
 *
 * termination_window_hours   — hours IT has to remove access after the termination
 *                              effective date before the request is flagged
 *                              "Out of Compliance".
 *
 * never_started_window_hours — hours IT has to revoke any pre-provisioned access
 *                              after HR marks a New Hire as "Never Started".
 */
return [
    'termination_window_hours'   => 72,
    'never_started_window_hours' => 72,
];
