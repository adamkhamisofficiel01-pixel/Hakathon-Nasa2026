@extends('layouts.app')
@section('title', __('ui.nav_map'))

@push('head')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css"
      integrity="sha512-h9FcoyWjHcOcmEVkxOfTLnmZFWIH0iZhZT1H2TbOq55xssQGEJHEaIm+PgoUaZbRvQTNTluNOEfb1ZRy6D3BOw=="
      crossorigin="anonymous" referrerpolicy="no-referrer">
@endpush

@section('content')
<section class="page-head">
    <h1>{{ __('ui.map_title') }}</h1>
    <p>{{ __('ui.map_desc') }}</p>
</section>

<div class="tabs" role="tablist" aria-label="{{ __('ui.map_title') }}">
    <button type="button" role="tab" class="tab on" aria-selected="true" data-metric="temperature">{{ __('ui.map_temp') }}</button>
    <button type="button" role="tab" class="tab" aria-selected="false" data-metric="precipitation">{{ __('ui.map_rain') }}</button>
</div>

<p id="map-status" class="status" role="status" aria-live="polite">{{ __('ui.loading') }}</p>

{{-- Leaflet expects a left-to-right container, even on Arabic pages --}}
<div id="map" class="map panel" dir="ltr"></div>
<p class="meta">{{ __('ui.map_faded') }}</p>

<section class="panel ranking">
    <h2 class="sec-sm" id="rank-title">{{ __('ui.map_temp') }}</h2>
    <ol id="ranking"></ol>
</section>

<p class="meta">{{ __('ui.source') }} : NASA POWER – T2M, PRECTOTCORR · {{ __('ui.period_label') }} : <span id="map-period">–</span></p>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"
        integrity="sha512-puJW3E/qXDqYp9IfhAI54BJEaWIfloJ7JWs7OeD5i6ruC9JZL1gERT1wjtwXFlh7CjE7ZJ+/vcRZRkIYIb6p4g=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    window.NM = {
        url: @json(route('api.trends.map')),
        cityUrl: @json(route('climate')),
        plannerUrl: @json(route('planner')),
        generic: @json(__('ui.err_generic')),
        rtl: @json(in_array(app()->getLocale(), ['ar', 'ary'])),
        locale: @json(app()->getLocale() === 'fr' ? 'fr-FR' : 'en-US'),
        t: {
            temp: @json(__('ui.map_temp')),
            rain: @json(__('ui.map_rain')),
            noData: @json(__('ui.map_no_data')),
            open: @json(__('ui.map_open')),
            plan: @json(__('ui.map_plan_here')),
            pLabel: @json(__('ui.p_label')),
            badges: {
                strong: @json(__('ui.badge_strong')),
                evidence: @json(__('ui.badge_evidence')),
                none: @json(__('ui.badge_none')),
            },
        },
    };
</script>
<script src="{{ asset('js/map.js') }}"></script>
@endpush
