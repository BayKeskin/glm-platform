{{-- Köşeler kutusu: kapak yazısının altındaki boşlukta, sade ve ince çerçeveli. --}}
<nav aria-label="{{ t('home.cornersTitle') }}" class="home-corners">
  <x-kicker>{{ t('home.cornersTitle') }}</x-kicker>
  <p class="home-corners-invite">{{ t($empty ? 'home.cornersInviteEmpty' : 'home.cornersInvite') }}</p>
  <div class="home-corner-links">
    @foreach (\App\Support\Taxonomy::corners() as $corner)
      <a href="{{ \App\View\Menu::issueHref([...$selection, 'corner' => $corner]) }}"
         class="home-corner-link{{ $corner === $selection['corner'] ? ' is-on' : '' }}"
         @if ($corner === $selection['corner']) aria-current="page" @endif>{{ t('corner.'.$corner) }}</a>
    @endforeach
  </div>
</nav>
