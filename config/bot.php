<?php

declare(strict_types=1);

return [
    'buttons' => [
        'documentation_url' => 'https://laravel.com/docs/',
        'free_laravel_course' => 'https://laravelfromscratch.com',
    ],

    'captcha' => [
        'enabled' => env('CAPTCHA_ENABLED', true),
    ],

    'admin_mention' => [
        'enabled' => env('ADMIN_MENTION_ENABLED', true),
        // Minimum seconds between two notifications triggered by the same user (0 = no limit)
        'cooldown_seconds' => (int) env('ADMIN_MENTION_COOLDOWN_SECONDS', 60),
    ],
];
