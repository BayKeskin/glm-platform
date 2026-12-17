<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $title ?? 'Tefrika' }}</title>
  @isset($description)<meta name="description" content="{{ $description }}">@endisset
  @if ($noindex ?? false)<meta name="robots" content="noindex">@endif
  <link rel="stylesheet" href="{{ asset('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset('css/tokens.css') }}">
  <link rel="stylesheet" href="{{ asset('css/base.css') }}">
  <link rel="stylesheet" href="{{ asset('css/header.css') }}">
  <link rel="stylesheet" href="{{ asset('css/forms.css') }}">
  <link rel="stylesheet" href="{{ asset('css/reader.css') }}">
  @foreach ($styles ?? [] as $css)
  <link rel="stylesheet" href="{{ asset('css/'.$css.'.css') }}">
  @endforeach
  <script src="{{ asset('js/qlm.js') }}" defer></script>
  @foreach ($scripts ?? [] as $js)
  <script src="{{ asset('js/'.$js.'.js') }}" defer></script>
  @endforeach
</head>
<body>
  @unless ($bare ?? false)
  <x-site-header :viewer="$viewer ?? null" :selection="$selection ?? null" :theme-title="$themeTitle ?? null" :resume-href="$resumeHref ?? null" :library="$library ?? null" :big="$big ?? false" />
  @endunless
  @yield('subbar')
  <main id="icerik" class="{{ $mainClass ?? 'q-page' }}">
    @yield('content')
  </main>
</body>
</html>
