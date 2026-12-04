<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClimateData extends Model
{
    protected $table = 'climate_data';
    protected $fillable = ['city_id', 'parameter', 'value', 'unit', 'recorded_at', 'source'];
    protected $casts = ['recorded_at' => 'date'];

    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
