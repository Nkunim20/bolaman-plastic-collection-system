<?php
declare(strict_types=1);

return [
    'roles' => [
        'household'          => 'Household',
        'collector'          => 'Collector',
        'aggregator'         => 'Aggregator',
        'recycling_plant'    => 'Recycling Plant',
        'finance'            => 'Finance Staff',
        'head_of_operations' => 'Head of Operations',
        'admin'              => 'System Administrator',
    ],

    // Exact Section 4 Account Creation Rules (hardcoded security invariant)
    'account_creation_matrix' => [
        'admin'              => ['admin', 'head_of_operations', 'collector', 'aggregator', 'recycling_plant', 'finance', 'household'],
        'head_of_operations' => ['collector', 'aggregator', 'recycling_plant', 'finance'],
        'household'          => [],
        'collector'          => [],
        'aggregator'         => [],
        'recycling_plant'    => [],
        'finance'            => [],
    ],

    // Roles that Head of Operations can suspend/deactivate (cannot touch admin or head_of_operations)
    'ops_manageable_roles' => [
        'collector',
        'aggregator',
        'recycling_plant',
        'finance',
        'household',
    ],

    // Hard-denied roles for sensitive privileged actions (cannot be overridden even via DB toggles)
    'privileged_roles' => ['admin', 'head_of_operations'],
];
