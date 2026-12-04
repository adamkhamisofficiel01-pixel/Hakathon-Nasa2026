<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SoilProfile extends Model
{
    protected $fillable = ['city_id', 'clay', 'sand', 'silt', 'soc', 'ph', 'nitrogen', 'texture_class', 'sample_lat', 'sample_lon', 'source', 'fetched_at'];

    protected $casts = [
        'clay' => 'float', 'sand' => 'float', 'silt' => 'float', 'soc' => 'float', 'ph' => 'float', 'nitrogen' => 'float',
        'sample_lat' => 'float', 'sample_lon' => 'float', 'fetched_at' => 'datetime',
    ];

    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
