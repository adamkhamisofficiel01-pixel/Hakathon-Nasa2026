<?php

// Messages for the validation rules used by the app (see ClimateController).

return [
    'required' => 'حقل :attribute مطلوب.',
    'integer' => 'يجب أن يكون :attribute عددا صحيحا.',
    'numeric' => 'يجب أن يكون :attribute رقما.',
    'exists' => 'القيمة المختارة لـ :attribute غير موجودة.',
    'min' => [
        'numeric' => 'يجب أن يكون :attribute :min على الأقل.',
        'string' => 'يجب أن يحتوي :attribute على :min حروف على الأقل.',
    ],
    'max' => [
        'numeric' => 'يجب ألا يتجاوز :attribute :max.',
        'string' => 'يجب ألا يتجاوز :attribute :max حروف.',
    ],
    'gte' => [
        'numeric' => 'يجب أن يكون :attribute أكبر من أو يساوي :value.',
    ],
    'required_without' => 'حقل :attribute مطلوب إذا لم يُحدَّد :values.',
    'required_with' => 'حقل :attribute مطلوب عند تحديد :values.',

    'in' => 'القيمة المختارة لـ :attribute غير صالحة.',
    'boolean' => 'يجب أن يكون :attribute نعم أو لا.',
    'between' => [
        'numeric' => 'يجب أن يكون :attribute بين :min و :max.',
    ],

    'attributes' => [
        'city_id' => 'المدينة',
        'texture' => 'قوام التربة',
        'ph' => 'درجة حموضة التربة',
        'om' => 'المادة العضوية',
        'om_pct' => 'المادة العضوية (%)',
        'soil_source' => 'مصدر التربة',
        'last' => 'محصول الموسم الماضي',
        'before' => 'المحصول الذي قبله',
        'irrigated' => 'الماء',
        'w_soil' => 'أولوية صحة التربة',
        'w_water' => 'أولوية الماء',
        'w_stability' => 'أولوية الاستقرار',
        'lat' => 'خط العرض',
        'lon' => 'خط الطول',
        'ha' => 'المساحة (هكتار)',
    ],
];
