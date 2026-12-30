<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="ltr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>{{ $title ?? 'Tefrika' }}</title>
  @isset($description)<meta name="description" content="{{ $description }}">@endisset
  @if ($noindex ?? false)<meta name="robots" content="noindex">@endif
  <link rel="stylesheet" href="{{ asset_v('css/fonts.css') }}">
  <link rel="stylesheet" href="{{ asset_v('css/tokens.css') }}">
  <link rel="stylesheet" href="{{ asset_v('css/base.css') }}">
  <link rel="stylesheet" href="{{ asset_v('css/header.css') }}">
  <link rel="stylesheet" href="{{ asset_v('css/forms.css') }}">
  <link rel="stylesheet" href="{{ asset_v('css/reader.css') }}">
  @foreach ($styles ?? [] as $css)
  <link rel="stylesheet" href="{{ asset_v('css/'.$css.'.css') }}">
  @endforeach
  <script src="{{ asset_v('js/qlm.js') }}" defer></script>
  @foreach ($scripts ?? [] as $js)
  <script src="{{ asset_v('js/'.$js.'.js') }}" defer></script>
  @endforeach
</head>
<body>
  @unless ($bare ?? false)
  <x-site-header :viewer="$viewer ?? null" :selection="$selection ?? null" :theme-title="$themeTitle ?? null" :resume-href="$resumeHref ?? null" :library="$library ?? null" :big="$big ?? false" />
  @endunless
  @yield('subbar')
  <main id="icerik" class="{{ $mainClass ?? 'q-page' }}">
    @if (session('qlm_error') && old('_window') && ! str_contains($__env->yieldPushContent('windows'), 'id="'.e(old('_window')).'"'))
      {{-- Hatası dönen pencere bu sayfada artık yoksa (kayıt bu arada değiştiyse) hata yutulmaz, sayfada gösterilir. --}}
      <x-notice kind="warn">{{ session('qlm_error') }}@if (session('qlm_fix')) <x-gap-fix :fix="session('qlm_fix')"/>@endif</x-notice>
    @endif
    @yield('content')
  </main>
  @stack('windows')
</body>
</html>
