<?php

return [
    'supervisor' => [
        'sms' => [
            'enabled' => true,
            'recipients' => [
                // '09120000000',
            ],
        ],
        'email' => [
            'enabled' => false,
            'recipients' => [
                // 'supervisor@example.com',
            ],
        ],
    ],

    'manager' => [
        'sms' => [
            'enabled' => true,
            'recipients' => [
                // '09120000000',
            ],
        ],
        'email' => [
            'enabled' => false,
            'recipients' => [
                // 'manager@example.com',
            ],
        ],
    ],
];
