<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClimateIndicator extends Model
{
    protected $fillable = ['city_id', 'year', 'indicator', 'value'];
    protected $casts = ['year' => 'integer', 'value' => 'float'];

    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
