<?php

return [
    'required' => 'Laukas :attribute yra privalomas.',
    'email' => 'Laukas :attribute turi būti teisingas el. paštas.',
    'max' => [
        'string' => 'Laukas :attribute negali būti ilgesnis nei :max simbolių.',
    ],
    'min' => [
        'string' => 'Laukas :attribute turi būti ne trumpesnis nei :min simbolių.',
    ],
    'attributes' => [
        'name' => 'vardas',
        'email' => 'el. paštas',
        'password' => 'slaptažodis',
    ],
    'roleInFamilyRequired' => 'Pasirink savo vaidmenį šeimoje.',
    'childNameRequiredWhenAdd' => 'Įvesk vaiko vardą.',
    'childEmailRequiredWhenAdd' => 'Įvesk vaiko el. paštą.',
    'childEmailUnique' => 'Toks vaiko el. paštas jau užimtas.',
    'childEmailSameAsParent' => 'Vaiko el. paštas turi skirtis nuo tėvo/globėjo el. pašto.',
    'childUsernameUnique' => 'Toks naudotojo vardas jau naudojamas.',
    'confirmed' => 'Slaptažodžio patvirtinimas nesutampa.',

];
