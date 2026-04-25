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
    ],
    'schema' => [
        'ldap_host' => [
            'label' => 'LDAP Host',
            'type' => 'text',
            'required' => true,
            'help' => 'Example: ldap://ad.example.com or ldaps://ad.example.com',
        ],
        'base_dn' => [
            'label' => 'Base Distinguished Name (DN)',
            'type' => 'text',
            'required' => true,
            'help' => 'Example: OU=Users,DC=example,DC=com',
        ],
        'bind_dn' => [
            'label' => 'Bind DN',
            'type' => 'text',
            'required' => true,
            'help' => 'Service account bind DN. For Active Directory, use full DN like: CN=username,OU=Users,DC=domain,DC=com or DOMAIN\\username format.',
        ],
        'bind_password' => [
            'label' => 'Bind Password',
            'type' => 'password',
            'required' => false,
            'help' => 'Leave blank to keep the saved password when editing.',
        ],
        'default_status' => [
            'label' => 'Imported Person Status',
            'type' => 'select',
            'required' => true,
            'options' => [
                'active' => 'Active',
                'terminated' => 'Terminated',
            ],
            'help' => 'Status assigned to imported Active Directory users.',
        ],
        'test_mode' => [
            'label' => 'Test Mode',
            'type' => 'checkbox',
            'required' => false,
            'help' => 'Enable test mode to use mock data instead of connecting to LDAP. Useful for development and testing.',
        ],
    ],
];
