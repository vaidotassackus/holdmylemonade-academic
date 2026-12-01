<?php

return [
    'owner_family_ids' => array_filter(array_map('intval', explode(',', (string) env('GROWTH_OWNER_FAMILY_IDS', '')))),
    'test_family_ids' => array_filter(array_map('intval', explode(',', (string) env('GROWTH_TEST_FAMILY_IDS', '')))),
    'timezone' => env('ADMIN_TIMEZONE', 'Europe/Vilnius'),

    // Only these reviewed campaign/creative codes may be linked to a family.
    'campaigns' => [
        'lt_family_start_01' => [
            'source' => 'meta',
            'medium' => 'paid_social',
            'variants' => ['clear_agreement', 'visible_effort', 'small_win_video'],
        ],
    ],
];
