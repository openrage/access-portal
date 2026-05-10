<?php

declare(strict_types=1);

return [
    'name' => 'Active Directory',
    'description' => 'Import Active Directory user staging records into the portal and mark them as imported.',
    'default' => [
        'ldap_host' => '',
        'base_dn' => '',
        'bind_dn' => '',
        'bind_password' => '',
        'default_status' => 'active',
        'test_mode' => false,
        'system' => '',                    // ← Single system this connector represents
    ],
    'schema' => [
        'ldap_host' => [
            'label' => 'LDAP Host',
            'type' => 'text',
            'required' => true,
            'help' => 'Example: ldap://ad.example.com',
        ],
        'base_dn' => [
            'label' => 'Base Distinguished Name (DN)',
            'type' => 'text',
            'required' => true,
        ],
        'bind_dn' => [
            'label' => 'Bind DN',
            'type' => 'text',
            'required' => true,
        ],
        'bind_password' => [
            'label' => 'Bind Password',
            'type' => 'password',
            'required' => false,
        ],
        'default_status' => [
            'label' => 'Imported Person Status',
            'type' => 'select',
            'required' => true,
            'options' => [
                'active' => 'Active',
                'terminated' => 'Terminated',
            ],
        ],
        'test_mode' => [
            'label' => 'Test Mode',
            'type' => 'checkbox',
            'required' => false,
        ],
        'system' => [                                      // ← New single system field
            'label' => 'System This Connector Represents',
            'type' => 'select',
            'required' => true,
            'help' => 'Choose which system this connector audits (e.g. AD)',
            'options' => [] // populated dynamically
        ],
    ],
];
