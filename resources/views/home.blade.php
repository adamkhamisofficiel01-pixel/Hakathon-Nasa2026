@extends('layouts.app')

@section('content')
<section class="hero">
    <h1>{{ __('ui.hero_title') }}</h1>
    <p>{{ __('ui.hero_sub') }}</p>
</section>

<section class="doors">
    {{-- Door 1: the rotation planner (the core). Decorative field strips, three seasons; colours come from app.css. --}}
    <a class="door door-planner" href="{{ route('planner') }}">
        <svg class="door-art" viewBox="0 0 240 90" aria-hidden="true">
            @foreach (['cereal', 'legume', 'cereal'] as $i => $fam)
                <rect class="strip-{{ $fam }}" x="{{ 6 + $i * 78 }}" y="18" width="70" height="54" rx="8"/>
                @for ($k = 0; $k < 4; $k++)
                    <line x1="{{ 14 + $i * 78 }}" x2="{{ 68 + $i * 78 }}" y1="{{ 30 + $k * 10 }}" y2="{{ 30 + $k * 10 }}"/>
                @endfor
            @endforeach
        </svg>
        <h2>{{ __('ui.home_planner_title') }}</h2>
        <p>{{ __('ui.home_planner_text') }}</p>
        <span class="btn btn-accent">{{ __('ui.enter_planner') }}</span>
    </a>

    {{-- Door 2: the evidence (trend view). Decorative bars (illustration only, not data). --}}
    <a class="door door-climate" href="{{ route('climate') }}">
        <svg class="door-art" viewBox="0 0 240 90" aria-hidden="true">
            @foreach ([22, 34, 58, 46, 30, 12, 6, 10, 26, 48, 62, 40] as $i => $h)
                <rect x="{{ 6 + $i * 19.5 }}" y="{{ 90 - $h }}" width="13" height="{{ $h }}" rx="2"/>
            @endforeach
        </svg>
        <h2>{{ __('ui.home_climate_title') }}</h2>
        <p>{{ __('ui.home_climate_text') }}</p>
        <span class="btn">{{ __('ui.enter_climate') }}</span>
    </a>
</section>

{{-- Secondary, optional tool: small outline card below the two doors (never competes with the planner) --}}
<section class="side-tool">
    <div>
        <h3>{{ __('ui.lc_title') }}</h3>
        <p>{{ __('ui.lc_home_text') }}</p>
    </div>
    <a class="btn btn-ghost" href="{{ route('land-check') }}">{{ __('ui.lc_home_btn') }}</a>
</section>

<section class="note">
    <h3>{{ __('ui.sources_title') }}</h3>
    <p>{{ __('ui.sources_text') }}</p>
    <p class="meta"><a href="{{ route('map') }}">{{ __('ui.home_map_title') }}</a> — {{ __('ui.home_map_text') }}</p>
</section>
@endsection
