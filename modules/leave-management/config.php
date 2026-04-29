<?php

/**
 * Leave Management Module — IT Checklist Configuration
 *
 * it_checklist_systems
 *   Names of systems that require IT action during a leave of absence.
 *   Values are matched case-insensitively against system_name in the Access Matrix.
 *   Only systems that appear in BOTH this list AND the employee's Access Matrix
 *   will be shown in the suspension / restoration checklist.
 *
 *   Set to an empty array to show ALL systems from the employee's Access Matrix.
 */
return [

    'it_checklist_systems' => [
        'AD',
        'SecureLink',
        // Add door-access or any other system names here as needed.
        // Names must match exactly (case-insensitive) the system_name in Manage Systems.
    ],

];
