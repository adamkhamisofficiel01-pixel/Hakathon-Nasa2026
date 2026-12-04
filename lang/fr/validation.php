<?php

// Messages for the validation rules used by the app (see ClimateController).

return [
    'required' => 'Le champ :attribute est obligatoire.',
    'integer' => 'Le champ :attribute doit être un nombre entier.',
    'numeric' => 'Le champ :attribute doit être un nombre.',
    'exists' => 'La valeur choisie pour :attribute n’existe pas.',
    'min' => [
        'numeric' => 'Le champ :attribute doit être au moins :min.',
        'string' => 'Le champ :attribute doit contenir au moins :min caractères.',
    ],
    'max' => [
        'numeric' => 'Le champ :attribute ne doit pas dépasser :max.',
        'string' => 'Le champ :attribute ne doit pas dépasser :max caractères.',
    ],
    'gte' => [
        'numeric' => 'Le champ :attribute doit être supérieur ou égal à :value.',
    ],
    'required_without' => 'Le champ :attribute est obligatoire si :values n’est pas indiqué.',
    'required_with' => 'Le champ :attribute est obligatoire quand :values est indiqué.',

    'in' => 'La valeur choisie pour :attribute n’est pas valide.',
    'boolean' => 'Le champ :attribute doit être oui ou non.',
    'between' => [
        'numeric' => 'Le champ :attribute doit être entre :min et :max.',
    ],

    'attributes' => [
        'city_id' => 'ville',
        'texture' => 'texture du sol',
        'ph' => 'pH du sol',
        'om' => 'matière organique',
        'om_pct' => 'matière organique (%)',
        'soil_source' => 'source du sol',
        'last' => 'culture de la saison dernière',
        'before' => 'culture d’avant',
        'irrigated' => 'eau',
        'w_soil' => 'priorité santé du sol',
        'w_water' => 'priorité eau',
        'w_stability' => 'priorité stabilité',
        'lat' => 'latitude',
        'lon' => 'longitude',
        'ha' => 'surface (hectares)',
    ],
];
