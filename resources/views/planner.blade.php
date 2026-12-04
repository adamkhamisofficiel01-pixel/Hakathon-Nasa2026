@extends('layouts.app')
@section('title', __('ui.planner_title'))

@php
    $catalog = config('crops.crops');
    $families = config('crops.families');
    $loc = app()->getLocale();
    $cropName = fn ($k) => $catalog[$k]['names'][$loc];
    $rtl = in_array($loc, ['ar', 'ary']);
@endphp

@push('head')
<meta name="csrf-token" content="{{ csrf_token() }}">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css"
      integrity="sha512-h9FcoyWjHcOcmEVkxOfTLnmZFWIH0iZhZT1H2TbOq55xssQGEJHEaIm+PgoUaZbRvQTNTluNOEfb1ZRy6D3BOw=="
      crossorigin="anonymous" referrerpolicy="no-referrer">
@endpush

@section('content')
<section class="page-head no-print">
    <h1>{{ __('ui.planner_title') }}</h1>
    <p>{{ __('ui.planner_desc') }}</p>
</section>

<form id="plan-form" class="planner no-print" novalidate>
    <ol class="stepper" aria-hidden="true">
        <li data-step="1" class="on">{{ __('ui.step1_title') }}</li>
        <li data-step="2">{{ __('ui.step2_title') }}</li>
        <li data-step="3">{{ __('ui.step3_title') }}</li>
    </ol>

    {{-- Step 1: the field --}}
    <fieldset class="panel step" data-step="1">
        <legend><span class="step-no">{{ __('ui.step', ['n' => 1]) }}</span> {{ __('ui.step1_title') }}</legend>
        <p class="help">{{ __('ui.step1_help') }}</p>
        @include('partials.field-picker')
        <div class="step-nav"><button type="button" class="btn" data-go="2" id="to-step-2" disabled>{{ __('ui.next') }}</button></div>
    </fieldset>

    {{-- Step 2: the soil (pre-filled from SoilGrids, editable) --}}
    <fieldset class="panel step" data-step="2" hidden>
        <legend><span class="step-no">{{ __('ui.step', ['n' => 2]) }}</span> {{ __('ui.step2_title') }}</legend>
        <p class="help" id="soil-help">{{ __('ui.step2_help') }}</p>
        <p class="notice" id="soil-none" hidden>{{ __('ui.soil_none') }}</p>
        <div class="soil-grid">
            <label>{{ __('ui.texture') }} <span class="src" data-for="texture"></span>
                <select id="texture" name="texture">
                    <option value="">{{ __('ui.texture_pick') }}</option>
                    @foreach (\App\Services\SoilMath::TEXTURES as $t)
                        <option value="{{ $t }}">{{ __('ui.tex_' . $t) }} — {{ __('ui.texgrp_' . \App\Services\SoilMath::textureGroup($t)) }}</option>
                    @endforeach
                </select>
            </label>
            <div class="ph-box">
                <label for="ph">{{ __('ui.ph') }} <span class="src" data-for="ph"></span></label>
                <div class="range-row">
                    <input type="range" id="ph" name="ph" min="4.5" max="9.5" step="0.1" value="7.8">
                    <output id="ph-out" for="ph" dir="ltr">7.8</output>
                </div>
                <label class="check"><input type="checkbox" id="ph-unknown"> {{ __('ui.ph_unknown') }}</label>
            </div>
            <div class="om-box" role="radiogroup" aria-labelledby="om-title">
                <span class="label" id="om-title">{{ __('ui.organic_matter') }} <span class="src" data-for="om"></span></span>
                <div class="seg">
                    @foreach (['low', 'medium', 'high'] as $om)
                        <label><input type="radio" name="om" value="{{ $om }}"> <span>{{ __('ui.om_' . $om) }}</span></label>
                    @endforeach
                </div>
            </div>
        </div>
        <details class="soil-test">
            <summary>{{ __('ui.soil_test') }}</summary>
            <p class="meta">{{ __('ui.soil_test_help') }}</p>
            <div class="soil-grid">
                <label>{{ __('ui.lab_ph') }} <input type="number" id="lab-ph" min="3" max="11" step="0.1" inputmode="decimal"></label>
                <label>{{ __('ui.lab_om') }} <input type="number" id="lab-om" min="0" max="20" step="0.1" inputmode="decimal"></label>
            </div>
        </details>
        <p class="meta" id="soil-credit" hidden>{{ __('ui.soilgrids_credit') }} <span id="soil-sample"></span></p>
        <div class="step-nav">
            <button type="button" class="btn btn-ghost" data-go="1">{{ __('ui.back') }}</button>
            <button type="button" class="btn" data-go="3">{{ __('ui.next') }}</button>
        </div>
    </fieldset>

    {{-- Step 3: last crops and priorities --}}
    <fieldset class="panel step" data-step="3" hidden>
        <legend><span class="step-no">{{ __('ui.step', ['n' => 3]) }}</span> {{ __('ui.step3_title') }}</legend>
        <div class="soil-grid">
            @foreach (['last' => 'last_crop', 'before' => 'before_crop'] as $field => $label)
                <label>{{ __('ui.' . $label) }}
                    <select id="{{ $field }}" name="{{ $field }}">
                        <option value="">{{ __('ui.crop_unknown') }}</option>
                        @foreach ($catalog as $k => $crop)
                            <option value="{{ $k }}" @selected($field === 'last' && $k === 'durum_wheat')>{{ $crop['names'][$loc] }}</option>
                        @endforeach
                        <option value="other">{{ __('ui.crop_other') }}</option>
                    </select>
                </label>
            @endforeach
            <div role="radiogroup" aria-labelledby="water-title">
                <span class="label" id="water-title">{{ __('ui.water_mode') }}</span>
                <div class="seg">
                    <label><input type="radio" name="irrigated" value="0" checked> <span>{{ __('ui.rainfed') }}</span></label>
                    <label><input type="radio" name="irrigated" value="1"> <span>{{ __('ui.irrigated') }}</span></label>
                </div>
            </div>
        </div>
        <h3 class="sub">{{ __('ui.priorities') }}</h3>
        <div class="sliders">
            @foreach (['w_soil' => 'prio_soil', 'w_water' => 'prio_water', 'w_stability' => 'prio_stability'] as $name => $label)
                <label>{{ __('ui.' . $label) }}
                    <span class="range-row">
                        <small>{{ __('ui.prio_low') }}</small>
                        <input type="range" name="{{ $name }}" id="{{ $name }}" min="0" max="100" step="10" value="50">
                        <small>{{ __('ui.prio_high') }}</small>
                    </span>
                </label>
            @endforeach
        </div>
        <div class="step-nav">
            <button type="button" class="btn btn-ghost" data-go="2">{{ __('ui.back') }}</button>
            <button type="submit" class="btn btn-accent" id="plan-btn">{{ __('ui.plan_btn') }}</button>
        </div>
    </fieldset>
</form>

<p id="plan-status" class="status" role="status" aria-live="polite" hidden></p>

{{-- Results (built by public/js/planner.js) --}}
<section id="results" class="results" hidden>
    <header class="results-head">
        <div>
            <p class="print-only print-brand">{{ __('ui.app_name') }} · {{ __('ui.app_sub') }}</p>
            <h1>{{ __('ui.results_title') }}</h1>
            <p id="results-for" class="lead-note"></p>
        </div>
        <div class="actions no-print">
            <button type="button" class="btn" id="share">{{ __('ui.share') }}</button>
            <a class="btn btn-ghost" id="whatsapp" target="_blank" rel="noopener">WhatsApp</a>
            <button type="button" class="btn btn-ghost" id="print">{{ __('ui.print') }}</button>
            <button type="button" class="btn btn-ghost" id="edit">{{ __('ui.new_plan') }}</button>
        </div>
    </header>
    <p id="share-status" class="meta no-print" role="status" aria-live="polite"></p>

    <div id="rotations" class="rotations"></div>

    <section class="shift">
        <h2 class="sec">{{ __('ui.shift_title') }}</h2>
        <p class="meta">{{ __('ui.shift_help') }}</p>
        <div class="headline headline-3" id="shift-cards"></div>
        <p class="no-print"><a id="climate-link" href="{{ route('climate') }}">{{ __('ui.see_climate') }} →</a></p>
    </section>

    <section class="why no-print">
        <h2 class="sec">{{ __('ui.why_not_title') }}</h2>
        <dl id="why-list" class="why-list"></dl>
        <details class="panel rejected">
            <summary id="rejected-title"></summary>
            <p class="meta">{{ __('ui.rejected_help') }}</p>
            <label class="inline">{{ __('ui.rejected_filter') }}
                <select id="rejected-filter"><option value="">{{ __('ui.rejected_all') }}</option></select>
            </label>
            <ul id="rejected-list" class="rejected-list"></ul>
            <button type="button" class="btn btn-ghost" id="rejected-more" hidden>{{ __('ui.rejected_more') }}</button>
        </details>
    </section>

    <section class="used">
        <h2 class="sec no-print">{{ __('ui.used_title') }}</h2>
        <ul class="no-print">
            <li>{{ __('ui.used_nasa') }} <a href="https://power.larc.nasa.gov/" class="no-print">power.larc.nasa.gov</a></li>
            <li>{{ __('ui.used_soil') }} {{ __('ui.soilgrids_credit') }} <a href="https://soilgrids.org/" class="no-print">soilgrids.org</a></li>
            <li>{{ __('ui.used_crops') }}</li>
            <li>{{ __('ui.used_method') }}</li>
        </ul>
        <details class="panel sources no-print">
            <summary>{{ __('ui.used_sources_link') }}</summary>
            <div class="table-wrap">
                <table>
                    <thead><tr><th></th><th>{{ __('ui.asm_rainfed_min') }}</th><th>{{ __('ui.asm_ph') }}</th><th>{{ __('ui.asm_heat_flowering') }}</th></tr></thead>
                    <tbody>
                    @foreach ($catalog as $k => $crop)
                        @continue($crop['family'] === 'fallow')
                        <tr>
                            <th>{{ $cropName($k) }}</th>
                            @foreach ([['rainfed_min', $crop['rainfed_min']['value'] . ' mm'], ['ph', $crop['ph']['min'] . '–' . $crop['ph']['max']], ['heat_flowering', $crop['heat_flowering']['value'] . ' °C']] as [$f, $val])
                                <td>
                                    <bdi dir="ltr">{{ $val }}</bdi>
                                    @if (($crop[$f]['source'] ?? '') === 'assumption')
                                        <span class="tag-assumption">{{ __('ui.tag_assumption') }}</span>
                                    @elseif (! empty($crop[$f]['url']))
                                        <a href="{{ $crop[$f]['url'] }}" title="{{ $crop[$f]['source'] }}">{{ str_contains($crop[$f]['url'], 'ecocrop') ? 'Ecocrop' : 'doi' }}</a>
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </details>
        <p class="print-only meta">{{ __('ui.print_sources') }}</p>
        <p class="caveat" id="caveat">{{ __('ui.caveat_planner') }}</p>
    </section>

    {{-- Discreet entry point to the secondary tool --}}
    <p class="lc-entry no-print">{{ __('ui.lc_planner_line') }} <a href="{{ route('land-check') }}">{{ __('ui.lc_planner_link') }} →</a></p>
</section>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"
        integrity="sha512-puJW3E/qXDqYp9IfhAI54BJEaWIfloJ7JWs7OeD5i6ruC9JZL1gERT1wjtwXFlh7CjE7ZJ+/vcRZRkIYIb6p4g=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    window.NM = {
        urls: {
            location: @json(route('api.location')),
            field: @json(route('api.field')),
            plan: @json(route('api.plan')),
            climate: @json(route('climate')),
        },
        rtl: @json($rtl),
        locale: @json($loc === 'fr' ? 'fr-FR' : 'en-US'),
        t: {
            loading: @json(__('ui.loading')),
            generic: @json(__('ui.err_generic')),
            fieldLoading: @json(__('ui.field_loading')),
            fieldReady: @json(__('ui.field_ready')),
            locating: @json(__('ui.locating')),
            geoError: @json(__('ui.geo_error')),
            planning: @json(__('ui.planning')),
            fromGrid: @json(__('ui.from_soilgrids')),
            fromYou: @json(__('ui.from_you')),
            sourceOf: @json(__('ui.source_of')),
            sample: @json(__('ui.soilgrids_sample')),
            resultsFor: @json(__('ui.results_for')),
            rainfed: @json(__('ui.rainfed')),
            irrigated: @json(__('ui.irrigated')),
            unknown: @json(__('ui.crop_unknown')),
            seasonLabel: @json(__('ui.season_label')),
            score: @json(__('ui.score')),
            rank: @json(__('ui.rank')),
            crit: { soil: @json(__('ui.crit_soil')), water: @json(__('ui.crit_water')), resilience: @json(__('ui.crit_resilience')), stability: @json(__('ui.crit_stability')) },
            scnTitle: @json(__('ui.scn_title')),
            scn: { dry: @json(__('ui.scn_dry')), normal: @json(__('ui.scn_normal')), hot: @json(__('ui.scn_hot')) },
            scnHelp: @json(__('ui.scn_help')),
            confidence: @json(__('ui.confidence')),
            whyNot: @json(__('ui.why_not')),
            carryover: @json(__('ui.carryover_title')),
            rejectedTitle: @json(__('ui.rejected_title')),
            copied: @json(__('ui.copied')),
            shareText: @json(__('ui.share_text')),
            badges: { strong: @json(__('ui.badge_strong')), evidence: @json(__('ui.badge_evidence')), none: @json(__('ui.badge_none')) },
        },
    };
</script>
<script src="{{ asset('js/field-picker.js') }}"></script>
<script src="{{ asset('js/planner.js') }}"></script>
@endpush
