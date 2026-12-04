@extends('layouts.app')
@section('title', __('ui.climate_title'))

@section('content')
<section class="page-head">
    <h1>{{ __('ui.climate_title') }}</h1>
    <p class="lead-note">{{ __('ui.climate_intro') }} <a href="{{ route('planner', ['city' => $selected]) }}" id="to-planner">{{ __('ui.nav_planner') }} →</a></p>
    <p>{{ __('ui.climate_desc') }}</p>
</section>

{{-- 1. City selector --}}
<div class="panel city-bar">
    <label class="f-city">{{ __('ui.city') }}
        <select id="city" name="city_id" required>
            @foreach ($cities as $c)
                <option value="{{ $c->id }}" @selected($c->id === $selected)>{{ $c->display_name }}</option>
            @endforeach
        </select>
    </label>
    <p class="meta" id="period" hidden>{{ __('ui.period_label') }} : <span id="period-range"></span></p>
</div>

<p id="trend-status" class="status" role="status" aria-live="polite" hidden></p>

<div id="trend" hidden>
    {{-- 2. Headline cards --}}
    <div class="headline">
        <article class="tcard" id="card-temp">
            <h2>{{ __('ui.trend_temp_title') }}</h2>
            <p class="tvalue"><bdi dir="ltr"><span class="num"></span> <span class="unit">°C</span></bdi> <small>{{ __('ui.per_decade') }}</small></p>
            <span class="badge"></span>
            <p class="sentence"></p>
            <p class="meta pval"></p>
        </article>
        <article class="tcard" id="card-rain">
            <h2>{{ __('ui.trend_rain_title') }}</h2>
            <p class="tvalue"><bdi dir="ltr"><span class="num"></span> <span class="unit">%</span></bdi> <small>{{ __('ui.per_decade') }}</small></p>
            <span class="badge"></span>
            <p class="sentence"></p>
            <p class="meta pval"></p>
        </article>
    </div>

    {{-- Third row: farmer indicators (from NASA POWER daily data) --}}
    <section class="farm" id="farm" hidden>
        <h2 class="sec">{{ __('ui.farm_title') }}</h2>
        <p class="farm-desc">{{ __('ui.farm_desc') }}</p>
        <div class="headline headline-3">
            @foreach (['hot_days', 'dry_days', 'max_dry_spell'] as $ind)
                <article class="tcard tcard-farm" id="card-{{ $ind }}" hidden>
                    <h3>{{ __("ui.ind_{$ind}_title") }}</h3>
                    <p class="tvalue"><bdi dir="ltr"><span class="num"></span></bdi> <small>{{ __('ui.days_per_decade') }}</small></p>
                    <span class="badge"></span>
                    <p class="sentence"></p>
                    <p class="meta recent"></p>
                    <p class="meta pval"></p>
                </article>
            @endforeach
        </div>
    </section>

    <p class="caveat" id="caveat"></p>

    <div class="tabs" role="tablist" aria-label="{{ __('ui.series_title') }}">
        <button type="button" role="tab" class="tab on" aria-selected="true" data-metric="temperature">{{ __('ui.tab_temp') }}</button>
        <button type="button" role="tab" class="tab" aria-selected="false" data-metric="precipitation">{{ __('ui.tab_rain') }}</button>
        <button type="button" role="tab" class="tab" aria-selected="false" data-metric="hot_days" hidden>{{ __('ui.tab_hot') }}</button>
        <button type="button" role="tab" class="tab" aria-selected="false" data-metric="dry_days" hidden>{{ __('ui.tab_dry') }}</button>
        <button type="button" role="tab" class="tab" aria-selected="false" data-metric="max_dry_spell" hidden>{{ __('ui.tab_spell') }}</button>
    </div>

    {{-- 3. Anomaly ("warming stripes") chart --}}
    <figure class="panel">
        <figcaption>{{ __('ui.anomaly_title') }}</figcaption>
        <div class="chart-box"><canvas id="chart-anom"></canvas></div>
        <p class="meta" id="anom-note"></p>
    </figure>

    {{-- 4. Annual series + Sen's slope line --}}
    <figure class="panel">
        <figcaption>{{ __('ui.series_title') }} — <span id="series-unit"></span></figcaption>
        <div class="chart-box"><canvas id="chart-series"></canvas></div>
    </figure>
</div>

{{-- 5. Source and method --}}
<section class="about">
    <p class="meta">{{ __('ui.source') }} : <span id="src">NASA POWER – T2M, PRECTOTCORR</span> · {{ __('ui.updated') }} <span id="upd">–</span></p>
    <details class="panel method">
        <summary>{{ __('ui.method_title') }}</summary>
        <p>{{ __('ui.method_data') }}</p>
        <p>{{ __('ui.method_sen') }}</p>
        <p>{{ __('ui.method_mk') }}</p>
        <p>{{ __('ui.method_baseline') }}</p>
        <p>{{ __('ui.method_farm') }}</p>
        <p><strong>{{ __('ui.trend_caveat') }}</strong></p>
    </details>
</section>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
    window.NM = {
        trendUrl: @json(route('api.trend')),
        loading: @json(__('ui.loading')),
        generic: @json(__('ui.err_generic')),
        rtl: @json(in_array(app()->getLocale(), ['ar', 'ary'])),
        // Arabic and Darija use Western digits with a decimal point, like the server-side sentences
        locale: @json(app()->getLocale() === 'fr' ? 'fr-FR' : 'en-US'),
        t: {
            annual: @json(__('ui.legend_annual')),
            trend: @json(__('ui.legend_trend')),
            baseline: @json(__('ui.legend_baseline')),
            unitTemp: @json(__('ui.unit_temp_year')),
            unitRain: @json(__('ui.unit_rain_year')),
            noteTemp: @json(__('ui.anomaly_note_temp')),
            noteRain: @json(__('ui.anomaly_note_rain')),
            noteHot: @json(__('ui.anomaly_note_hot')),
            noteDry: @json(__('ui.anomaly_note_dry')),
            noteSpell: @json(__('ui.anomaly_note_spell')),
            unitHot: @json(__('ui.unit_hot_year')),
            unitDry: @json(__('ui.unit_dry_year')),
            unitSpell: @json(__('ui.unit_spell_year')),
            days: @json(__('ui.unit_days')),
            recentMean: @json(__('ui.recent_mean')),
            pLabel: @json(__('ui.p_label')),
            perDecade: @json(__('ui.per_decade')),
        },
    };
</script>
<script src="{{ asset('js/climate.js') }}"></script>
@endpush
