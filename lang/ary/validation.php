<?php

// Messages for the validation rules used by the app (see ClimateController).

return [
    'required' => 'خاصك تعمر :attribute.',
    'integer' => ':attribute خاصو يكون رقم كامل.',
    'numeric' => ':attribute خاصو يكون رقم.',
    'exists' => ':attribute اللي ختاريتي ما كاينش.',
    'min' => [
        'numeric' => ':attribute خاصو يكون على الأقل :min.',
        'string' => ':attribute خاصو يكون فيه على الأقل :min حروف.',
    ],
    'max' => [
        'numeric' => ':attribute ما خاصوش يفوت :max.',
        'string' => ':attribute ما خاصوش يفوت :max حروف.',
    ],
    'gte' => [
        'numeric' => ':attribute خاصو يكون كبر من ولا يساوي :value.',
    ],
    'required_without' => 'خاصك تعمر :attribute إلا ما عطيتيش :values.',
    'required_with' => 'خاصك تعمر :attribute ملي كتعطي :values.',

    'in' => 'القيمة اللي ختاريتي لـ :attribute ما صالحاش.',
    'boolean' => ':attribute خاصو يكون إيه ولا لا.',
    'between' => [
        'numeric' => ':attribute خاصو يكون بين :min و :max.',
    ],

    'attributes' => [
        'city_id' => 'المدينة',
        'texture' => 'نوع التربة',
        'ph' => 'الحموضة ديال التربة',
        'om' => 'المادة العضوية',
        'om_pct' => 'المادة العضوية (%)',
        'soil_source' => 'المصدر ديال التربة',
        'last' => 'الزريعة ديال العام اللي فات',
        'before' => 'الزريعة اللي قبلها',
        'irrigated' => 'الما',
        'w_soil' => 'الأولوية ديال التربة',
        'w_water' => 'الأولوية ديال الما',
        'w_stability' => 'الأولوية ديال العوام الخايبين',
        'lat' => 'خط العرض',
        'lon' => 'خط الطول',
        'ha' => 'المساحة (بالهكتار)',
    ],
];
