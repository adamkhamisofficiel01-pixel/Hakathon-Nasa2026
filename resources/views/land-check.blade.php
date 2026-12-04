@extends('layouts.app')
@section('title', __('ui.lc_title'))

{{--
    "Land check before buying" (secondary tool). Step 1 reuses the planner's field picker; the report is rendered
    here from LandCheckService (GET /land-check?city_id=&ha=&irrigated= is also the shareable URL).
    Suitability classes use neutral badges only (no good/bad colours).
--}}
@php
    $loc = app()->getLocale();
    $catalog = config('crops.crops');
    $families = config('crops.families');
    $cropName = fn ($k) => $catalog[$k]['names'][$loc] ?? $k;
    $crops = fn (array $keys) => implode($loc === 'fr' ? ', ' : '، ', array_map($cropName, $keys));
    $n = fn ($v, int $d = 0) => $v === null ? '–' : number_format((float) $v, $d, $loc === 'fr' ? ',' : '.', $loc === 'fr' ? ' ' : ',');
    $signed = fn ($v, int $d = 1) => $v === null ? '–' : (($v > 0 ? '+' : ($v < 0 ? '−' : '')) . $n(abs($v), $d));
    $conf = fn ($c) => __('ui.badge_' . ($c ?? 'none'));
    $r = $report;
@endphp

@push('head')
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css"
      integrity="sha512-h9FcoyWjHcOcmEVkxOfTLnmZFWIH0iZhZT1H2TbOq55xssQGEJHEaIm+PgoUaZbRvQTNTluNOEfb1ZRy6D3BOw=="
      crossorigin="anonymous" referrerpolicy="no-referrer">
@endpush

@section('content')
<section class="page-head no-print">
    <h1>{{ __('ui.lc_title') }}</h1>
    <p>{{ __('ui.lc_desc') }}</p>
</section>

<form id="lc-form" class="planner no-print" method="GET" action="{{ route('land-check') }}" novalidate @if ($r) hidden @endif>
    <fieldset class="panel step">
        <legend><span class="step-no">{{ __('ui.step', ['n' => 1]) }}</span> {{ __('ui.lc_step_place') }}</legend>
        @include('partials.field-picker')
        @error('city_id') <p class="error">{{ $message }}</p> @enderror
        @error('lat') <p class="error">{{ $message }}</p> @enderror
    </fieldset>

    <fieldset class="panel step">
        <legend><span class="step-no">{{ __('ui.step', ['n' => 2]) }}</span> {{ __('ui.lc_step_land') }}</legend>
        <div class="soil-grid">
            <label>{{ __('ui.lc_hectares') }}
                <input type="number" name="ha" id="ha" min="0.1" max="1000" step="0.1" inputmode="decimal" value="{{ $ha }}" required>
            </label>
            <div role="radiogroup" aria-labelledby="lc-water-title">
                <span class="label" id="lc-water-title">{{ __('ui.water_mode') }}</span>
                <div class="seg">
                    <label><input type="radio" name="irrigated" value="0" @checked(! $irrigated)> <span>{{ __('ui.rainfed') }}</span></label>
                    <label><input type="radio" name="irrigated" value="1" @checked($irrigated)> <span>{{ __('ui.lc_irrigation_planned') }}</span></label>
                </div>
            </div>
        </div>
        @error('ha') <p class="error">{{ $message }}</p> @enderror
        <div class="step-nav">
            <button type="submit" class="btn btn-accent" id="lc-btn" disabled>{{ __('ui.lc_run') }}</button>
        </div>
        <p id="lc-status" class="status" role="status" aria-live="polite" hidden></p>
    </fieldset>
</form>

@if ($r)
<article class="lc-report" id="report">
    <header class="results-head">
        <div>
            <p class="print-only print-brand">{{ __('ui.app_name') }} · {{ __('ui.lc_title') }}</p>
            <h1>{{ __('ui.lc_report_title') }}</h1>
            <p class="lead-note">
                {{ $location['name'] }} · <bdi dir="ltr">{{ $n($r['hectares'], floor($r['hectares']) == $r['hectares'] ? 0 : ($r['hectares'] < 10 ? 2 : 1)) }}</bdi> {{ __('ui.lc_ha') }}
                · {{ $r['mode'] === 'irrigated' ? __('ui.lc_irrigation_planned') : __('ui.rainfed') }}
            </p>
        </div>
        <div class="actions no-print">
            <button type="button" class="btn" id="lc-share" data-url="{{ $share_url }}">{{ __('ui.lc_share') }}</button>
            <button type="button" class="btn btn-ghost" id="lc-print">{{ __('ui.print') }}</button>
            <a class="btn btn-ghost" href="{{ route('land-check') }}">{{ __('ui.lc_new') }}</a>
        </div>
    </header>
    <p id="lc-share-status" class="meta no-print" role="status" aria-live="polite"></p>
    <p class="caveat">{{ __('ui.lc_screening') }}</p>

    {{-- 1. Summary --}}
    <section class="panel lc-summary">
        <h2 class="sec">1. {{ __('ui.lc_s_summary') }}</h2>
        @if ($r['summary']['class'])
            <div class="lc-verdict">
                <span class="lc-class" data-class="{{ $r['summary']['class'] }}">{{ $r['summary']['class'] }}</span>
                <div>
                    <p class="lc-big">{{ __('ui.lc_class_' . $r['summary']['class']) }}</p>
                    <p>{{ __('ui.lc_ref_use', ['crop' => $cropName($r['summary']['crop'])]) }}</p>
                </div>
            </div>
            <p><strong>{{ __('ui.lc_limiting') }} :</strong>
                @if ($r['summary']['limiting'])
                    {{ __('ui.lc_f_' . $r['summary']['limiting']) }} — {{ __('ui.lc_lim_' . $r['summary']['limiting']) }}
                @else
                    {{ __('ui.lc_lim_none') }}
                @endif
            </p>
            @if ($r['summary']['opportunities'])
                <p><strong>{{ __('ui.lc_opportunities') }} :</strong></p>
                <ul class="lc-list">
                    @foreach ($r['summary']['opportunities'] as $o)
                        <li>{{ __('ui.lc_opp_' . $o['code'], isset($o['crops']) ? ['crops' => $crops($o['crops'])] : []) }}</li>
                    @endforeach
                </ul>
            @endif
        @else
            <p class="notice">{{ __('ui.lc_no_climate') }}</p>
        @endif
        <div class="lc-conf">
            <p><strong>{{ __('ui.lc_data_conf') }} :</strong>
                <span class="badge-conf" data-level="{{ $r['summary']['confidence']['level'] }}">{{ __('ui.lc_conf_' . $r['summary']['confidence']['level']) }}</span></p>
            <ul class="meta">
                @foreach ($r['summary']['confidence']['reasons'] as $c)
                    <li>{{ __('ui.lc_cr_' . $c['code'], [
                        'n' => $c['n'] ?? '', 'km' => $c['km'] ?? '', 'pct' => $c['pct'] ?? '',
                        'sources' => isset($c['sources']) ? implode($loc === 'fr' ? ', ' : '، ', array_map(fn ($s) => __('ui.lc_src_' . $s), $c['sources'])) : '',
                    ]) }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- 2. Soil --}}
    <section class="lc-sec">
        <h2 class="sec">2. {{ __('ui.lc_s_soil') }}</h2>
        @if ($s = $r['soil'])
            <div class="table-wrap">
                <table class="lc-table">
                    <tbody>
                    <tr><th>{{ __('ui.texture') }}</th><td>{{ __('ui.tex_' . $s['texture']) }} ({{ __('ui.texgrp_' . $s['texture_group']) }})</td><td>{{ __('ui.lc_tex_' . $s['texture_group']) }}</td></tr>
                    <tr><th>{{ __('ui.lc_ph') }}</th><td><bdi dir="ltr">{{ $n($s['ph'], 1) }}</bdi></td><td>{{ $s['ph_band'] ? __('ui.lc_ph_' . $s['ph_band']) : '' }}</td></tr>
                    <tr><th>{{ __('ui.lc_soc') }}</th><td><bdi dir="ltr">{{ $n($s['soc'], 1) }} g/kg</bdi> · {{ __('ui.lc_om') }} <bdi dir="ltr">{{ $n($s['om_percent'], 1) }} %</bdi></td><td>{{ $s['organic_matter'] ? __('ui.lc_om_' . $s['organic_matter']) : '' }}</td></tr>
                    <tr><th>{{ __('ui.lc_nitrogen') }}</th><td><bdi dir="ltr">{{ $n($s['nitrogen'], 2) }} g/kg</bdi></td><td>{{ __('ui.lc_nitrogen_help') }}</td></tr>
                    <tr><th>{{ __('ui.lc_fractions') }}</th><td><bdi dir="ltr">{{ $n($s['clay']) }} / {{ $n($s['sand']) }} / {{ $n($s['silt']) }} %</bdi></td><td>{{ __('ui.lc_fractions_help') }}</td></tr>
                    @if ($s['k_factor'] !== null)
                        <tr><th>{{ __('ui.lc_kfactor') }}</th><td><bdi dir="ltr">{{ $n($s['k_factor'], 3) }}</bdi> <small>t·ha·h/(ha·MJ·mm)</small></td><td>{{ __('ui.lc_kfactor_help') }}</td></tr>
                    @endif
                    </tbody>
                </table>
            </div>
            <p class="meta">{{ __('ui.lc_soil_source') }}
                @if ($s['sample']['lat'] !== null) {{ __('ui.soilgrids_sample', ['lat' => $n($s['sample']['lat'], 2), 'lon' => $n($s['sample']['lon'], 2)]) }} @endif
            </p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_soil_missing') }}</p>
        @endif

        {{-- Relief: NASA SRTM 30 m via Open Topo Data --}}
        <h3 class="sub">{{ __('ui.lc_relief') }}</h3>
        @if ($t = $r['terrain'])
            <div class="table-wrap">
                <table class="lc-table">
                    <tbody>
                    <tr><th>{{ __('ui.lc_elevation') }}</th><td><bdi dir="ltr">{{ $n($t['elevation']) }} m</bdi></td><td></td></tr>
                    <tr><th>{{ __('ui.lc_f_slope') }}</th><td><bdi dir="ltr">{{ $n($t['slope_pct'], 1) }} %</bdi> <span class="lc-class lc-class-sm" data-class="{{ $t['class'] }}">{{ $t['class'] }}</span></td><td>{{ __('ui.lc_slope_' . $t['class']) }}</td></tr>
                    </tbody>
                </table>
            </div>
            <p class="meta">{{ __('ui.lc_relief_source', ['lat' => $n($t['sample']['lat'], 3), 'lon' => $n($t['sample']['lon'], 3)]) }}</p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_relief_missing') }}</p>
        @endif
    </section>

    {{-- 3. Climate (from the stored season profile and annual temperature trend) --}}
    <section class="lc-sec">
        <h2 class="sec">3. {{ __('ui.lc_s_climate') }}</h2>
        @php $cl = $r['climate']; @endphp
        @if ($cl['season_rain'])
            <div class="table-wrap">
                <table class="lc-table">
                    <thead><tr><th></th><th>{{ __('ui.lc_typical') }}</th><th>{{ __('ui.lc_recent') }}</th><th>{{ __('ui.lc_trend') }}</th></tr></thead>
                    <tbody>
                    @if ($t = $cl['temperature'])
                        <tr><th>{{ __('ui.lc_mean_temp') }}</th>
                            <td><bdi dir="ltr">{{ $n($t['baseline_mean'], 1) }} °C</bdi> <small>(1991–2020)</small></td>
                            <td><bdi dir="ltr">{{ $n($t['recent_mean'], 1) }} °C</bdi> <small><bdi dir="ltr">({{ $t['recent_from'] }}–{{ $t['recent_to'] }})</bdi></small></td>
                            <td><bdi dir="ltr">{{ $signed($t['slope_per_decade'], 2) }} °C</bdi> {{ __('ui.per_decade') }} <span class="badge lc-badge" data-conf="{{ $t['confidence'] }}">{{ $conf($t['confidence']) }}</span></td></tr>
                    @endif
                    @foreach (['season_rain' => ['mm', 0], 'spring_heat_days' => ['days', 1], 'frost_days' => ['days', 1]] as $k => [$unit, $d])
                        @continue(! $cl[$k])
                        @php $i = $cl[$k]; @endphp
                        <tr><th>{{ __('ui.lc_ind_' . $k) }}</th>
                            <td><bdi dir="ltr">{{ $n($i['median'], $d) }}</bdi> {{ __('ui.lc_unit_' . $unit) }}
                                @if ($k === 'season_rain') <small>· {{ __('ui.lc_dry_year') }} <bdi dir="ltr">{{ $n($i['p20']) }}</bdi></small> @endif</td>
                            <td><bdi dir="ltr">{{ $n($i['recent_mean'], $d) }}</bdi> {{ __('ui.lc_unit_' . $unit) }} <small><bdi dir="ltr">({{ $i['recent_from'] }}–{{ $i['recent_to'] }})</bdi></small></td>
                            <td><bdi dir="ltr">{{ $signed($i['slope_per_decade'], $d) }}</bdi> {{ __('ui.per_decade') }} <span class="badge lc-badge" data-conf="{{ $i['confidence'] }}">{{ $conf($i['confidence']) }}</span></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="meta">{{ __('ui.lc_climate_source', ['from' => $cl['season_rain']['from'], 'to' => $cl['season_rain']['to'], 'n' => $cl['season_rain']['n']]) }}</p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_no_climate') }}</p>
        @endif
    </section>

    {{-- 4. Water --}}
    <section class="lc-sec">
        <h2 class="sec">4. {{ __('ui.lc_s_water') }}</h2>
        @if ($dr = $r['water']['drought'])
            <p>{{ __('ui.lc_drought_def', ['mm' => $n($dr['threshold_mm']), 'median' => $n($dr['median_mm'])]) }}</p>
            <div class="headline headline-3 lc-cards">
                <div class="panel"><h3>{{ __('ui.lc_drought_base') }}</h3><p class="lc-num"><bdi dir="ltr">{{ $n($dr['baseline_pct']) }} %</bdi></p><p class="meta">1991–2020</p></div>
                <div class="panel"><h3>{{ __('ui.lc_drought_recent') }}</h3><p class="lc-num"><bdi dir="ltr">{{ $n($dr['recent_pct']) }} %</bdi></p><p class="meta"><bdi dir="ltr">{{ $dr['recent_from'] }}–{{ $dr['recent_to'] }}</bdi>@if ($dr['drought_years']) · {{ __('ui.lc_drought_years') }} <bdi dir="ltr">{{ implode(', ', $dr['drought_years']) }}</bdi>@endif</p></div>
                @if ($w = $r['water']['wetness'])
                    <div class="panel"><h3>{{ __('ui.lc_wetness') }}</h3><p class="lc-num"><bdi dir="ltr">{{ $n($w['median'], 2) }}</bdi></p>
                        <p class="meta">{{ __('ui.lc_trend') }} <bdi dir="ltr">{{ $signed($w['slope_per_decade'], 3) }}</bdi> {{ __('ui.per_decade') }} · {{ $conf($w['confidence']) }}</p></div>
                @endif
            </div>
            <p class="meta">{{ __('ui.lc_wetness_help') }}</p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_no_climate') }}</p>
        @endif
        {{-- Irrigation need: FAO-56 water balance (Kc × ET0 − effective rain), shown as a range --}}
        <h3 class="sub">{{ __('ui.lc_irr_title') }}</h3>
        @if ($irr = $r['water']['irrigation'])
            @php
                $shown = $r['mode'] === 'irrigated'
                    ? array_keys($irr['crops'])
                    : collect($r['rotations'])->pluck('sequence')->flatten()->push($r['summary']['crop'])
                        ->filter(fn ($k) => $k && isset($irr['crops'][$k]))->unique()->values()->all();
                $haTxt = $n($r['hectares'], floor($r['hectares']) == $r['hectares'] ? 0 : 1);
            @endphp
            <p>{{ __('ui.lc_irr_intro') }}</p>
            <div class="table-wrap">
                <table class="lc-table">
                    <thead><tr><th></th><th>{{ __('ui.lc_irr_median') }}</th><th>{{ __('ui.lc_irr_dry') }}</th><th>{{ __('ui.lc_irr_volume', ['ha' => $haTxt]) }}</th></tr></thead>
                    <tbody>
                    @foreach ($shown as $k)
                        @php $c = $irr['crops'][$k]; @endphp
                        <tr><th>{{ $cropName($k) }}</th>
                            <td><bdi dir="ltr">≈ {{ $n($c['median_mm']) }} mm</bdi></td>
                            <td><bdi dir="ltr">≈ {{ $n($c['dry_mm']) }} mm</bdi></td>
                            <td><bdi dir="ltr">{{ $n($c['m3_median']) }} – {{ $n($c['m3_dry']) }} m³</bdi></td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <p class="meta">{{ __('ui.lc_irr_method_' . $irr['method'], ['pct' => $irr['hargreaves_pct']]) }}
                @if ($irr['et0_annual_mm']) {{ __('ui.lc_irr_et0', ['mm' => $n($irr['et0_annual_mm'])]) }} @endif
                {{ __('ui.lc_irr_caveat') }}</p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_irr_missing') }}</p>
        @endif
        <p class="lc-warning" role="note"><strong>⚠ {{ __('ui.lc_groundwater_title') }}</strong> {{ __('ui.lc_groundwater') }}</p>
    </section>

    {{-- 5. Environmental risks --}}
    <section class="lc-sec">
        <h2 class="sec">5. {{ __('ui.lc_s_risks') }}</h2>
        @php
            $level = fn (?string $class) => match ($class) { null => 'na', 'S1' => 'low', 'S2' => 'moderate', default => 'high' };
            $heatClass = $r['crops'][$r['summary']['crop'] ?? 'durum_wheat'][$r['mode']]['factors']['spring_heat'] ?? null;
            $hr = $r['water']['heavy_rain'];
            $risks = [
                ['drought', $level($dr['class'] ?? null), 'medium', []],
                ['heat', $level($heatClass), 'medium', []],
                ['heavy_rain', $hr['level'] ?? 'na', $hr ? 'medium' : null, $hr ? ['mm' => $hr['mm'], 'median' => $n($hr['median'], 1), 'recent' => $n($hr['recent_mean'], 1), 'max' => $n($hr['max'])] : ['mm' => 30, 'median' => '–', 'recent' => '–', 'max' => '–']],
                ['erosion', $r['erosion']['level'] ?? 'na', $r['erosion'] ? 'low' : null, $r['erosion'] ? ['k' => $n($r['erosion']['k'], 3), 'slope' => $n($r['erosion']['slope_pct'], 1)] : []],
                ['fire', $r['fire']['level'] ?? 'na', $r['fire'] ? 'medium' : null, $r['fire'] ? ['near' => $r['fire']['near_km'], 'far' => $r['fire']['far_km'], 'yn' => $r['fire']['years_near'], 'yf' => $r['fire']['years_far'], 'n' => $r['fire']['years_covered'], 'from' => $r['fire']['from'], 'to' => $r['fire']['to']] : []],
                ['flood', 'na', null, []],
            ];
        @endphp
        <div class="table-wrap">
            <table class="lc-table">
                <thead><tr><th>{{ __('ui.lc_risk') }}</th><th>{{ __('ui.lc_level') }}</th><th>{{ __('ui.lc_method') }}</th></tr></thead>
                <tbody>
                @foreach ($risks as [$code, $lvl, $c, $params])
                    <tr><th>{{ __('ui.lc_risk_' . $code) }}</th>
                        <td><span class="lc-level" data-level="{{ $lvl }}">{{ __('ui.lc_lvl_' . $lvl) }}</span></td>
                        <td>{{ $lvl === 'na' && Lang::has('ui.lc_risk_' . $code . '_method_na') ? __('ui.lc_risk_' . $code . '_method_na') : __('ui.lc_risk_' . $code . '_method', $params) }}@if ($c) <small>· {{ __('ui.lc_data_conf') }} : {{ __('ui.lc_conf_' . $c) }}</small>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @if ($fi = $r['fire'])
            @php $fireYears = array_filter($fi['by_year'], fn ($c) => $c['far'] > 0); @endphp
            <p class="meta lc-fire">{{ __('ui.lc_fire_label') }}
                @if ($fireYears)
                    {{ __('ui.lc_fire_years', ['far' => $fi['far_km']]) }}
                    <bdi dir="ltr">@foreach ($fireYears as $y => $c){{ $y }}: {{ $c['far'] }}@if ($c['near']) ({{ $c['near'] }} ≤ {{ $fi['near_km'] }} km)@endif{{ $loop->last ? '' : ' · ' }}@endforeach</bdi>
                @endif
            </p>
        @endif
    </section>

    {{-- 6. Agricultural potential (crop catalog + planner, called as is) --}}
    <section class="lc-sec">
        <h2 class="sec">6. {{ __('ui.lc_s_potential') }}</h2>

        {{-- Vegetation history (MODIS NDVI, optional): a hint about past land use, not proof --}}
        <h3 class="sub">{{ __('ui.lc_veg_title') }}</h3>
        @if ($v = $r['vegetation'])
            @php
                $W = 600; $H = 180; $padL = 34; $padB = 22; $padT = 8;
                $x = fn ($slot) => $padL + $slot * ($W - $padL - 8) / 22;
                $y = fn ($ndvi) => $padT + (1 - min(1, max(0, $ndvi / 0.9))) * ($H - $padT - $padB);
                $line = fn (array $vals) => implode(' ', array_filter(array_map(fn ($s, $val) => $val === null ? null : round($x($s), 1) . ',' . round($y($val), 1), array_keys($vals), $vals)));
                $months = explode(',', __('ui.lc_months'));
            @endphp
            <p>{{ __('ui.lc_veg_pattern_' . $v['pattern'], ['clear' => $v['clear_years'], 'n' => $v['n_years']]) }}</p>
            <figure class="ndvi" dir="ltr">
                <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ __('ui.lc_veg_title') }}">
                    @foreach ([0, 0.3, 0.6, 0.9] as $g)
                        <line class="ndvi-grid" x1="{{ $padL }}" x2="{{ $W - 8 }}" y1="{{ $y($g) }}" y2="{{ $y($g) }}"/>
                        <text class="ndvi-tick" x="{{ $padL - 4 }}" y="{{ $y($g) + 4 }}" text-anchor="end">{{ $n($g, 1) }}</text>
                    @endforeach
                    @foreach ($months as $i => $mName)
                        @continue($i % 2 === 1)
                        <text class="ndvi-tick" x="{{ $x($i * 23 / 12 + 0.5) }}" y="{{ $H - 6 }}" text-anchor="middle">{{ $mName }}</text>
                    @endforeach
                    <polyline class="ndvi-median" points="{{ $line($v['curve']) }}"/>
                    <polyline class="ndvi-latest" points="{{ $line($v['latest']) }}"/>
                </svg>
                <figcaption class="meta">
                    <span class="ndvi-key ndvi-key-median"></span> {{ __('ui.lc_veg_median', ['from' => $v['from'], 'to' => $v['to']]) }}
                    · <span class="ndvi-key ndvi-key-latest"></span> {{ __('ui.lc_veg_latest', ['year' => ($v['to'] - 1) . '–' . $v['to']]) }}
                </figcaption>
            </figure>
            <p class="meta">{{ __('ui.lc_veg_method') }} {{ __('ui.lc_veg_hint') }}</p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_veg_missing') }}</p>
        @endif

        <h3 class="sub">{{ __('ui.lc_crop_classes') }}</h3>
        @if ($r['crops'])
            <p class="meta">{{ __('ui.lc_classes_help') }}</p>
            <div class="table-wrap">
                <table class="lc-table lc-crops">
                    <thead><tr><th></th><th>{{ __('ui.rainfed') }}</th><th>{{ __('ui.irrigated') }}</th></tr></thead>
                    <tbody>
                    @foreach ($r['crops'] as $k => $row)
                        <tr><th>{{ $cropName($k) }}</th>
                            @foreach (['rainfed', 'irrigated'] as $m)
                                <td>@if ($row[$m])
                                    <span class="lc-class lc-class-sm" data-class="{{ $row[$m]['class'] }}">{{ $row[$m]['class'] }}</span>
                                    @if ($row[$m]['limiting']) <small>{{ __('ui.lc_f_' . $row[$m]['limiting']) }}</small> @endif
                                @endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if ($r['rotations'])
                <h3 class="sub">{{ __('ui.lc_rotations') }}</h3>
                <p class="meta">{{ __('ui.lc_rotations_help') }}</p>
                <ol class="lc-rotations">
                    @foreach ($r['rotations'] as $rot)
                        <li>
                            <ol class="chips">
                                @foreach ($rot['sequence'] as $i => $k)
                                    <li class="chip" style="--chip: var(--{{ $families[$catalog[$k]['family']]['color'] }})">
                                        <span class="chip-season">{{ __('ui.season_label', ['season' => $i + 1]) }}</span>
                                        <strong class="chip-crop">{{ $cropName($k) }}</strong>
                                    </li>
                                @endforeach
                            </ol>
                        </li>
                    @endforeach
                </ol>
            @endif
            <p class="no-print"><a class="btn" href="{{ $planner_url }}">{{ __('ui.lc_to_planner') }} →</a></p>
        @else
            <p class="notice">{{ __('ui.lc_not_assessed') }} — {{ __('ui.lc_no_climate') }}</p>
        @endif
    </section>

    {{-- 7. Limits (always visible, never collapsible) --}}
    <section class="lc-sec lc-limits">
        <h2 class="sec">7. {{ __('ui.lc_s_cannot') }}</h2>
        <ul class="lc-list">
            @foreach (['groundwater', 'rights', 'salinity', 'title', 'access', 'market', 'price', 'permit', 'micro'] as $k)
                <li>{{ __('ui.lc_cannot_' . $k) }}</li>
            @endforeach
        </ul>
    </section>

    {{-- 8. Checks before buying --}}
    <section class="lc-sec">
        <h2 class="sec">8. {{ __('ui.lc_s_checks') }}</h2>
        <ul class="lc-checks">
            @foreach (['lab', 'abh', 'wells', 'title', 'visit', 'onca'] as $k)
                <li><span aria-hidden="true">☐</span> {{ __('ui.lc_check_' . $k) }}</li>
            @endforeach
        </ul>
    </section>

    {{-- 9. Sources and method --}}
    <section class="lc-sec lc-sources">
        <h2 class="sec">9. {{ __('ui.lc_s_sources') }}</h2>
        <div class="table-wrap">
            <table class="lc-table">
                <thead><tr><th>{{ __('ui.lc_dataset') }}</th><th>{{ __('ui.lc_resolution') }}</th><th>{{ __('ui.lc_license') }}</th><th>{{ __('ui.lc_date') }}</th></tr></thead>
                <tbody>
                @foreach (config('land_check.datasets') as $key => $ds)
                    <tr><th><a href="{{ $ds['url'] }}">{{ $ds['name'] }}</a></th><td><bdi dir="ltr">{{ $ds['resolution'] }}</bdi></td><td>{{ __('ui.lc_lic_' . $ds['license']) }}</td>
                        <td><bdi dir="ltr">{{ match ($key) {
                            'nasa_power' => ($r['climate']['season_rain']['from'] ?? '–') . '–' . ($r['climate']['season_rain']['to'] ?? '–'),
                            'soilgrids' => $r['soil']['fetched_at'] ?? '–',
                            default => '2026-11-14',
                        } }}</bdi></td></tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p>{{ __('ui.lc_method_text') }} <a href="{{ config('land_check.framework.url') }}">FAO (1976)</a></p>
        <p class="meta">{{ __('ui.lc_assumptions', ['n' => count($r['assumptions'])]) }}</p>
        <p class="caveat">{{ __('ui.lc_disclaimer') }}</p>
    </section>
</article>
@endif
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"
        integrity="sha512-puJW3E/qXDqYp9IfhAI54BJEaWIfloJ7JWs7OeD5i6ruC9JZL1gERT1wjtwXFlh7CjE7ZJ+/vcRZRkIYIb6p4g=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    window.LC = { t: { preparing: @json(__('ui.lc_preparing')), copied: @json(__('ui.copied')) } };
</script>
<script src="{{ asset('js/field-picker.js') }}"></script>
<script src="{{ asset('js/land-check.js') }}"></script>
@endpush
