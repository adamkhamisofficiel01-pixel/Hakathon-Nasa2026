<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Elevation and slope of a location (NASA SRTM 30 m via Open Topo Data), used by the land check. */
class TerrainProfile extends Model
{
    protected $fillable = ['city_id', 'sample_lat', 'sample_lon', 'elevation', 'slope_pct', 'source', 'fetched_at'];

    protected $casts = [
        'sample_lat' => 'float', 'sample_lon' => 'float', 'elevation' => 'float', 'slope_pct' => 'float',
        'fetched_at' => 'datetime',
    ];

    public function city()
    {
        return $this->belongsTo(City::class);
    }
}
