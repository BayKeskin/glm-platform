{{--
  Bütün ekranlarda aynı üst çubuk: solda ad ve unvan (giriş yoksa "Giriş"), ortada logo, sağda kitaplık ve
  menü. Başka öge taşımaz; ekrana özgü eylemler altındaki ikinci satıra (x-subbar) gider.
  Değişkenler: viewer (App\Auth\Viewer|null), selection, themeTitle, resumeHref, library (continue/newParts), big.
--}}
@props(['viewer' => null, 'selection' => null, 'themeTitle' => null, 'resumeHref' => null, 'library' => null, 'big' => false])
@php($menu = \App\View\Menu::build($viewer, $selection, $themeTitle, $resumeHref))
<header class="hdr">
  @if ($viewer)
    <div class="hdr-who">
      <span class="hdr-name">{{ $viewer->displayName }}</span>
      <span class="hdr-role">{{ $viewer->title }}</span>
    </div>
  @else
    <a href="{{ href('H-10') }}" class="hdr-login">{{ t('ui.login') }}</a>
  @endif

  <a href="{{ href('O-01') }}" class="{{ $big ? 'hdr-logo-big' : 'hdr-logo' }}" aria-label="{{ t('ui.homeLabel') }}">Tefrika</a>

  <div class="hdr-icons">
    <details class="hdr-pop">
      <summary aria-label="{{ t('ui.library') }}">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="4.5" width="4" height="15"/><rect x="7.5" y="4.5" width="4" height="15"/><path d="M13.4 6.3l3.4-.9 3.6 13.3-3.4.9z"/><path d="M5.5 8v2M9.5 8v2"/></svg>
      </summary>
      <div role="dialog" aria-label="{{ t('ui.libraryTitle') }}" class="hdr-float">
        @if ($viewer)
          @foreach ([['continueReading', $library['continue'] ?? []], ['newParts', $library['newParts'] ?? []]] as [$label, $rows])
            @if ($rows)
              <div role="group" aria-label="{{ t('ui.'.$label) }}">
                <div class="hdr-group-label">{{ t('ui.'.$label) }}</div>
                @foreach ($rows as $r)<a class="hdr-row" href="{{ $r['href'] }}">{{ $r['label'] }}</a>@endforeach
              </div>
            @endif
          @endforeach
          <div role="group" aria-label="{{ t('ui.library') }}">
            <div class="hdr-group-label">{{ t('ui.library') }}</div>
            <a class="hdr-row" href="{{ href('O-11') }}">{{ t('ui.readingList') }}</a>
            <a class="hdr-row" href="{{ href('O-11') }}">{{ t('ui.seeAll') }}</a>
          </div>
        @else
          <div role="group" aria-label="{{ t('ui.library') }}">
            <div class="hdr-group-label">{{ t('ui.library') }}</div>
            <a class="hdr-row" href="{{ href('H-10') }}">{{ t('ui.libraryGuest') }}</a>
          </div>
        @endif
      </div>
    </details>
    <details class="hdr-pop">
      <summary aria-label="{{ t('ui.menu') }}">
        <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
      </summary>
      <nav aria-label="{{ t('ui.menu') }}" class="hdr-float">
        {{-- Akordiyon: aynı name taşıyan details öğelerinden yalnızca biri açık kalır (betik gerekmez). İlk açılışta Köşeler açık. --}}
        @foreach ($menu as $g)
          <details class="hdr-acc" name="hdr-menu" @if($g['id'] === 'corners') open @endif>
            <summary class="hdr-acc-head">{{ $g['label'] }}</summary>
            @foreach ($g['rows'] as $r)
              <a href="{{ $r['href'] }}" class="{{ ($r['selected'] ?? false) ? 'hdr-row-selected' : 'hdr-row' }}" @if($r['selected'] ?? false) aria-current="page" @endif>{{ $r['label'] }}</a>
            @endforeach
            @isset($g['note'])<div class="hdr-note">{{ $g['note'] }}</div>@endisset
          </details>
        @endforeach
      </nav>
    </details>
  </div>
</header>
