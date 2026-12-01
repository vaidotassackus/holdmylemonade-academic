<?php

return [
    'currency_name' => 'Lemo',
    'levels' => [
        // total earned Lemo thresholds -> level
        0 => 1,
        100 => 2,
        250 => 3,
        500 => 4,
        1000 => 5,
    ],
    'streak_break_hours' => 48, // loose rule: if 2 days missed, streak resets
];
