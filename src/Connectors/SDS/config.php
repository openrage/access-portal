<?php

declare(strict_types=1);

return [
    'name'        => 'SDS',
    'description' => 'Import SDS user records using badge number suffix matching.',
    'default'     => [
        'dsn'                => '',
        'db_username'        => '',
        'db_password'        => '',
        'sql_query'          => "select em.login, em.firstname, em.lastname, em.IsInactive\nfrom temp em\nwhere em.IsInactive = 0",
        'badge_match_digits' => '4',
        'system'             => '',
    ],
    'schema' => [
        'dsn' => [
            'label'    => 'Database DSN',
            'type'     => 'text',
            'required' => true,
            'help'     => 'SQL Server via FreeTDS (recommended): dblib:host=myserver:1433;dbname=mydb  |  SQL Server via ODBC Driver 18: sqlsrv:Server=myserver,1433;Database=mydb;TrustServerCertificate=1',
        ],
        'db_username' => [
            'label'    => 'Database Username',
            'type'     => 'text',
            'required' => false,
        ],
        'db_password' => [
            'label'    => 'Database Password',
            'type'     => 'password',
            'required' => false,
        ],
        'sql_query' => [
            'label'    => 'User Import SQL Query',
            'type'     => 'textarea',
            'required' => true,
            'help'     => 'Query must return columns: login, firstname, lastname. Return only active employees.',
        ],
        'badge_match_digits' => [
            'label'    => 'Badge Match Digits',
            'type'     => 'select',
            'required' => true,
            'options'  => [
                '4' => 'Last 4 digits',
                '5' => 'Last 5 digits',
            ],
            'help' => 'Number of trailing badge number digits used when matching CMP records to master HR people.',
        ],
        'system' => [
            'label'    => 'System This Connector Represents',
            'type'     => 'select',
            'required' => true,
            'help'     => 'Choose which system this connector audits.',
            'options'  => [], // populated dynamically by the admin UI
        ],
    ],
];
