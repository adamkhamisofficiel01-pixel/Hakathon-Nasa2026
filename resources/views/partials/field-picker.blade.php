{{--
    Field picker shared by the rotation planner and the land check: preset city, "use my location", or a pin on the
    map (snapped to the NASA POWER grid by POST /api/field). Behaviour: public/js/field-picker.js.
    Needs: $cities (collection), $selected (id|null), Leaflet loaded by the page.
--}}
@php
    $pickerDots = $cities->where('is_preset', true)->map(fn ($c) => [
        'id' => $c->id, 'name' => $c->display_name, 'lat' => (float) $c->latitude, 'lon' => (float) $c->longitude,
    ])->values();
    $pickerConfig = [
        'urls' => ['location' => route('api.location'), 'field' => route('api.field')],
        'bounds' => \App\Services\FieldLocator::BOUNDS,
        'cities' => $pickerDots,
        't' => [
            'loading' => __('ui.loading'),
            'generic' => __('ui.err_generic'),
            'fieldLoading' => __('ui.field_loading'),
            'fieldReady' => __('ui.field_ready'),
            'locating' => __('ui.locating'),
            'geoError' => __('ui.geo_error'),
        ],
    ];
@endphp
<div class="field-pick">
    <label>{{ __('ui.pick_city') }}
        <select id="city" name="city_id">
            <option value="">{{ __('ui.pick_city_none') }}</option>
            @foreach ($cities as $c)
                <option value="{{ $c->id }}" data-lat="{{ $c->latitude }}" data-lon="{{ $c->longitude }}" @selected($c->id === $selected)>{{ $c->display_name }}</option>
            @endforeach
        </select>
    </label>
    <span class="or">{{ __('ui.or') }}</span>
    <button type="button" class="btn btn-ghost" id="locate">{{ __('ui.use_location') }}</button>
</div>
<p class="map-hint">{{ __('ui.pick_map') }}</p>
{{-- Leaflet expects a left-to-right container, even on Arabic pages --}}
<div id="field-map" class="field-map" dir="ltr" data-picker='@json($pickerConfig)'></div>
<p id="field-status" class="status" role="status" aria-live="polite" hidden></p>
<p id="field-note" class="meta" hidden>{{ __('ui.field_grid_note') }}</p>
