<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class City extends Model
{
    protected $fillable = ['name', 'name_ar', 'region', 'latitude', 'longitude', 'is_preset'];

    protected $casts = ['is_preset' => 'boolean', 'power_elevation' => 'float'];

    public function climateData()
    {
        return $this->hasMany(ClimateData::class);
    }

    public function soilProfile()
    {
        return $this->hasOne(SoilProfile::class);
    }

    /** Name in the current language: Arabic name in ar / ary when known, else the French/Latin name. */
    public function getDisplayNameAttribute(): string
    {
        if ($this->is_preset === false) {
            // A farmer's field (snapped to the NASA POWER grid): "Point 31.50, −8.13", localized.
            $fr = app()->getLocale() === 'fr';
            $fmt = fn ($v) => str_replace(['-', '.'], ['−', $fr ? ',' : '.'], sprintf('%.2f', round((float) $v, 2)));

            return __('ui.point_name', ['lat' => $fmt($this->latitude), 'lon' => $fmt($this->longitude)]);
        }

        return in_array(app()->getLocale(), ['ar', 'ary'], true) && $this->name_ar ? $this->name_ar : $this->name;
    }
}
