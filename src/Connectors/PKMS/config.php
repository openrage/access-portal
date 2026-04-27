<?php

declare(strict_types=1);

return [
    'name'        => 'PKMS',
    'description' => 'Import PKMS user records using username (first initial + lastname).',
    'default'     => [
        'dsn'                => '',
        'db_username'        => '',
        'db_password'        => '',
        'sql_query'          => "SELECT 
    us.UserName AS login,
    
    -- FirstName from Profile
    SUBSTRING(
        p.PropertyValuesString,
        CAST(SUBSTRING(p.PropertyNames, CHARINDEX('FirstName:S:', p.PropertyNames) + 13, 
                       CHARINDEX(':', p.PropertyNames, CHARINDEX('FirstName:S:', p.PropertyNames) + 13) 
                       - CHARINDEX('FirstName:S:', p.PropertyNames) - 13) AS int) + 1,
        CAST(SUBSTRING(p.PropertyNames, 
                       CHARINDEX(':', p.PropertyNames, CHARINDEX('FirstName:S:', p.PropertyNames) + 13) + 1,
                       CHARINDEX(':', p.PropertyNames, 
                                 CHARINDEX(':', p.PropertyNames, CHARINDEX('FirstName:S:', p.PropertyNames) + 13) + 1)
                       - CHARINDEX(':', p.PropertyNames, CHARINDEX('FirstName:S:', p.PropertyNames) + 13) - 1) AS int)
    ) AS FirstName,

    -- LastName from Profile
    SUBSTRING(
        p.PropertyValuesString,
        CAST(SUBSTRING(p.PropertyNames, CHARINDEX('LastName:S:', p.PropertyNames) + 12, 
                       CHARINDEX(':', p.PropertyNames, CHARINDEX('LastName:S:', p.PropertyNames) + 12) 
                       - CHARINDEX('LastName:S:', p.PropertyNames) - 12) AS int) + 1,
        CAST(SUBSTRING(p.PropertyNames, 
                       CHARINDEX(':', p.PropertyNames, CHARINDEX('LastName:S:', p.PropertyNames) + 12) + 1,
                       CHARINDEX(':', p.PropertyNames, 
                                 CHARINDEX(':', p.PropertyNames, CHARINDEX('LastName:S:', p.PropertyNames) + 12) + 1)
                       - CHARINDEX(':', p.PropertyNames, CHARINDEX('LastName:S:', p.PropertyNames) + 12) - 1) AS int)
    ) AS LastName,
    0 as isinactive

FROM aspnet_Users us
INNER JOIN aspnet_Membership mem ON us.UserId = mem.UserId
INNER JOIN aspnet_Profile p ON us.UserId = p.UserId
WHERE mem.IsApproved = 1;",
        'badge_match_digits' => '4',   // kept for schema compatibility (ignored in code)
        'system'             => 'PKMS',
    ],
    'schema' => [
        // ... (same as you provided, I recommend removing the badge_match_digits field later if you want)
        'dsn' => [ /* same */ ],
        'db_username' => [ /* same */ ],
        'db_password' => [ /* same */ ],
        'sql_query' => [ /* same */ ],
        'badge_match_digits' => [ /* kept for now */ ],
        'system' => [ /* same */ ],
    ],
];