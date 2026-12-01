<?php

return [
    'supported_locales' => ['en', 'lt', 'de'],
    'default_locale' => 'en',

    'pages' => [
        // Legal pages
        'privacy' => [
            'en' => ['slug' => 'privacy', 'component' => 'Static/Privacy'],
            'lt' => ['slug' => 'privatumas', 'component' => 'Static/Privacy'],
            'de' => ['slug' => 'datenschutz', 'component' => 'Static/Privacy'],
        ],
        'terms' => [
            'en' => ['slug' => 'terms', 'component' => 'Static/Terms'],
            'lt' => ['slug' => 'taisykles', 'component' => 'Static/Terms'],
            'de' => ['slug' => 'agb', 'component' => 'Static/Terms'],
        ],
        'about' => [
            'en' => ['slug' => 'about', 'component' => 'Static/About'],
            'lt' => ['slug' => 'apie', 'component' => 'Static/About'],
            'de' => ['slug' => 'ueber-uns', 'component' => 'Static/About'],
        ],
        'contact' => [
            'en' => ['slug' => 'contact', 'component' => 'Static/Contact'],
            'lt' => ['slug' => 'kontaktai', 'component' => 'Static/Contact'],
            'de' => ['slug' => 'kontakt', 'component' => 'Static/Contact'],
        ],
        'cookies' => [
            'en' => ['slug' => 'cookies', 'component' => 'Static/Cookies'],
            'lt' => ['slug' => 'slapukai', 'component' => 'Static/Cookies'],
            'de' => ['slug' => 'cookies', 'component' => 'Static/Cookies'],
        ],

        // Info pages
        'how-it-works' => [
            'en' => ['slug' => 'how-it-works', 'component' => 'Static/HowItWorks'],
            'lt' => ['slug' => 'kaip-tai-veikia', 'component' => 'Static/HowItWorks'],
            'de' => ['slug' => 'so-funktionierts', 'component' => 'Static/HowItWorks'],
        ],
        'for-parents' => [
            'en' => ['slug' => 'for-parents', 'component' => 'Static/ForParents'],
            'lt' => ['slug' => 'tevams', 'component' => 'Static/ForParents'],
            'de' => ['slug' => 'fuer-eltern', 'component' => 'Static/ForParents'],
        ],
        'rewards-system' => [
            'en' => ['slug' => 'rewards-system', 'component' => 'Static/RewardsSystem'],
            'lt' => ['slug' => 'atlygio-sistema', 'component' => 'Static/RewardsSystem'],
            'de' => ['slug' => 'belohnungssystem', 'component' => 'Static/RewardsSystem'],
        ],

        // SEO pages
        'chore-rewards' => [
            'en' => ['slug' => 'chore-rewards-for-kids', 'component' => 'Static/ChoreRewards'],
            'lt' => ['slug' => 'atlygis-uz-darbus-vaikams', 'component' => 'Static/ChoreRewards'],
            'de' => ['slug' => 'belohnungen-fuer-aufgaben', 'component' => 'Static/ChoreRewards'],
        ],
        'habit-tracking' => [
            'en' => ['slug' => 'habit-tracking-for-kids', 'component' => 'Static/HabitTracking'],
            'lt' => ['slug' => 'iprociu-sekimas-vaikams', 'component' => 'Static/HabitTracking'],
            'de' => ['slug' => 'gewohnheiten-tracker', 'component' => 'Static/HabitTracking'],
        ],
        'morning-routine' => [
            'en' => ['slug' => 'morning-routine-for-kids', 'component' => 'Static/MorningRoutine'],
            'lt' => ['slug' => 'ryto-rutina-vaikams', 'component' => 'Static/MorningRoutine'],
            'de' => ['slug' => 'morgenroutine-fuer-kinder', 'component' => 'Static/MorningRoutine'],
        ],
        'evening-routine' => [
            'en' => ['slug' => 'evening-routine-for-kids', 'component' => 'Static/EveningRoutine'],
            'lt' => ['slug' => 'vakaro-rutina-vaikams', 'component' => 'Static/EveningRoutine'],
            'de' => ['slug' => 'abendroutine-fuer-kinder', 'component' => 'Static/EveningRoutine'],
        ],
        'school-habits' => [
            'en' => ['slug' => 'school-habits-for-kids', 'component' => 'Static/SchoolHabits'],
            'lt' => ['slug' => 'mokyklos-iprociai-vaikams', 'component' => 'Static/SchoolHabits'],
            'de' => ['slug' => 'schulgewohnheiten-fuer-kinder', 'component' => 'Static/SchoolHabits'],
        ],
        'kids-savings' => [
            'en' => ['slug' => 'kids-savings-app', 'component' => 'Static/KidsSavings'],
            'lt' => ['slug' => 'vaiku-finansinis-ugdymas', 'component' => 'Static/KidsSavings'],
            'de' => ['slug' => 'kinder-spar-app', 'component' => 'Static/KidsSavings'],
        ],
        'chore-chart' => [
            'en' => ['slug' => 'chore-chart-for-kids', 'component' => 'Static/ChoreChart'],
            'lt' => ['slug' => 'namu-darbu-lentele-vaikams', 'component' => 'Static/ChoreChart'],
            'de' => ['slug' => 'aufgabentafel-fuer-kinder', 'component' => 'Static/ChoreChart'],
        ],
        // This page has no translation keys, so its title and description
        // live here and reach the page through its seo props.
        'smart-goal-generator' => [
            'en' => [
                'slug' => 'tools/smart-goal-generator-for-kids',
                'component' => 'Static/SmartGoalGenerator',
                'metaTitle' => 'Free SMART Goal Generator for Kids',
                'metaDescription' => 'Turn a child’s wish into a specific, measurable SMART goal. Free goal generator with age-friendly examples, a deadline, and a first reward.',
            ],
            'lt' => [
                'slug' => 'irankiai/smart-tikslu-generatorius-vaikams',
                'component' => 'Static/SmartGoalGenerator',
                'metaTitle' => 'SMART tikslų generatorius vaikams',
                'metaDescription' => 'Paverskite vaiko norą konkrečiu ir pamatuojamu SMART tikslu. Nemokamas generatorius su terminu, pavyzdžiais ir pirmu atlygiu.',
            ],
            'de' => [
                'slug' => 'tools/smart-ziele-generator-fuer-kinder',
                'component' => 'Static/SmartGoalGenerator',
                'metaTitle' => 'Kostenloser SMART-Ziele-Generator für Kinder',
                'metaDescription' => 'Verwandelt den Wunsch eines Kindes in ein konkretes, messbares SMART-Ziel. Kostenlos mit Frist, Beispielen und erster Belohnung.',
            ],
        ],
    ],
];
