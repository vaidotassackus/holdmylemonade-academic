<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Šeimos ekranas - bendri tekstai
    |--------------------------------------------------------------------------
    */

    'title' => 'Šeimos nariai',
    'manage' => 'Valdyk šeimos suaugusiuosius ir vaikus: pridėk, redaguok, kviesk ir šalink narius.',

    'adults' => 'Suaugusieji',
    'kids' => 'Vaikai',

    'role' => 'Šeimos rolė',
    'roleInFamily' => 'Rolė šeimoje',

    /*
    |--------------------------------------------------------------------------
    | Mygtukai / veiksmai
    |--------------------------------------------------------------------------
    */

    'invite' => [
        'send' => 'Siųsti kvietimą',
    ],

    'btn' => [
        'createChild' => 'Pridėti vaiką',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tušti sąrašai
    |--------------------------------------------------------------------------
    */

    'empty' => [
        'adults' => 'Šiuo metu nėra pridėtų suaugusių šeimos narių.',
        'kids' => 'Šiuo metu nėra pridėtų vaikų.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Patvirtinimo dialogai
    |--------------------------------------------------------------------------
    */

    'confirm' => [
        'removeAdult' => 'Ar tikrai nori pašalinti šį suaugusį šeimos narį?',
        'removeKid' => 'Ar tikrai nori pašalinti šį vaiką?',
    ],

    /*
    |--------------------------------------------------------------------------
    | Užuominos formose
    |--------------------------------------------------------------------------
    */

    'newPasswordOptional' => 'Naujas slaptažodis (pasirinktinai)',

    /*
    |--------------------------------------------------------------------------
    | Toast pranešimai (naudojami frontende)
    |--------------------------------------------------------------------------
    */

    'toast' => [
        'inviteSent' => 'Kvietimas išsiųstas.',
        'inviteFailed' => 'Nepavyko išsiųsti kvietimo.',
        'saved' => 'Pakeitimai išsaugoti.',
        'saveFailed' => 'Nepavyko išsaugoti pakeitimų.',
        'removed' => 'Narys pašalintas.',
        'removeFailed' => 'Nepavyko pašalinti nario.',
        'childCreated' => 'Vaikas sėkmingai pridėtas.',
        'childCreateFailed' => 'Nepavyko pridėti vaiko.',
        'childRemoved' => 'Vaikas sėkmingai pašalintas.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Backend žinutės (suaugusieji + vaikai)
    |--------------------------------------------------------------------------
    */

    'backend' => [
        // suaugusieji
        'invited' => 'Suaugęs šeimos narys pakviestas.',
        'updated' => 'Suaugusio šeimos nario duomenys atnaujinti.',
        'deleted' => 'Suaugęs šeimos narys pašalintas.',
        'must_have_admin' => 'Bent vienas šeimos administratorius privalo likti.',
        'cannot_delete_self' => 'Negalite pašalinti savęs.',
        'cannot_delete_last_admin' => 'Negalima pašalinti paskutinio šeimos administratoriaus.',

        // vaikai
        'child_created' => 'Vaikas sėkmingai pridėtas. Jeigu nurodytas el. paštas, išsiųstas kvietimas.',
        'child_updated' => 'Vaiko duomenys atnaujinti.',
        'child_deleted' => 'Vaikas pašalintas.',
        'cannot_edit_child' => 'Negalima redaguoti šio vaiko.',
        'cannot_delete_child' => 'Negalima ištrinti šio vaiko.',
    ],

    'validation' => [
        'email_or_username_required' => 'Būtina įvesti el. paštą arba naudotojo vardą.',
    ],

];
