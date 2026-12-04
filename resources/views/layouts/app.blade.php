@php($rtl = in_array(app()->getLocale(), ['ar', 'ary']))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'ary' ? 'ar-MA' : app()->getLocale() }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@hasSection('title')@yield('title') · {{ __('ui.app_name') }}@else{{ __('ui.app_name') }} · {{ __('ui.app_sub') }}@endif</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500;12..96,700&family=Cairo:wght@400;600;700&display=swap" rel="stylesheet">
    @stack('head')
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="top">
    <a class="brand" href="{{ route('home') }}">
        <span class="brand-mark" aria-hidden="true"></span>
        <span><strong>{{ __('ui.app_name') }}</strong><small>{{ __('ui.app_sub') }}</small></span>
    </a>
    <nav aria-label="Navigation">
        <a href="{{ route('planner') }}" @class(['on' => request()->routeIs('planner')])>{{ __('ui.nav_planner') }}</a>
        <a href="{{ route('climate') }}" @class(['on' => request()->routeIs('climate')])>{{ __('ui.nav_climate') }}</a>
        <a href="{{ route('map') }}" @class(['on' => request()->routeIs('map')])>{{ __('ui.nav_map') }}</a>
    </nav>
    <div class="langs" role="group" aria-label="Langue">
        <a href="{{ route('lang', 'fr') }}" @class(['on' => app()->getLocale() === 'fr']) lang="fr">FR</a>
        <a href="{{ route('lang', 'ar') }}" @class(['on' => app()->getLocale() === 'ar']) lang="ar">عربية</a>
        <a href="{{ route('lang', 'ary') }}" @class(['on' => app()->getLocale() === 'ary']) lang="ar-MA">دارجة</a>
    </div>
</header>

<main>@yield('content')</main>

<footer class="foot">
    <p>{{ __('ui.disclaimer') }}</p>
    <p>{{ __('ui.built_for') }}</p>
    <p class="no-print"><a href="{{ route('land-check') }}">{{ __('ui.lc_title') }}</a></p>
</footer>
@stack('scripts')
</body>
</html>
