@extends('layouts.app', ['bare' => true, 'noindex' => true])
@section('content')
<div class="q-narrow">
  <h1 class="q-title">{{ t('setup.title') }}</h1>
  <p class="q-lead">{{ t('setup.intro') }}</p>
  @if ($wrong ?? false)<p class="q-error" role="alert">{{ t('setup.wrongKey') }}</p>@endif

  @if (! $authorized)
    <form method="POST" action="{{ url('/kurulum') }}">
      @csrf
      <x-field name="key" type="password" :label="t('setup.keyLabel')" :hint="t('setup.keyHint')" required autocomplete="off" />
      <x-primary-button>{{ t('setup.enter') }}</x-primary-button>
    </form>
  @else
    @if ($notice)<p class="q-notice" role="status">{{ $notice }}</p>@endif
    @if ($error)<p class="q-error" role="alert">{{ $error }}</p>@endif

    <h2 class="q-subtitle">{{ t('setup.checksTitle') }}</h2>
    <ul class="q-list">
      @foreach ($checks as $c)
        <li>
          <x-status-label :kind="$c['state'] === 'ok' ? 'green' : ($c['state'] === 'warn' ? 'yellow' : 'red')">{{ t('setup.'.$c['state']) }}</x-status-label>
          {{ $c['label'] }}
          @if (! empty($c['note']))<div class="q-hint">{{ $c['note'] }}</div>@endif
        </li>
      @endforeach
    </ul>

    <h2 class="q-subtitle">{{ t('setup.testMailTitle') }}</h2>
    <p class="q-hint">{{ t('setup.testMailIntro') }}</p>
    <form method="POST" action="{{ url('/kurulum') }}">
      @csrf
      <input type="hidden" name="key" value="{{ $key }}">
      <x-field name="to" type="email" :label="t('setup.testMailTo')" required autocomplete="off" />
      <x-text-link :submit="true" name="action" value="testmail">{{ t('setup.testMailRun') }}</x-text-link>
    </form>

    <h2 class="q-subtitle">{{ t('setup.mailLogTitle') }}</h2>
    <p class="q-hint">{{ t('setup.mailLogIntro') }}</p>
    @if ($mailLog === [])
      <p class="q-hint">{{ t('setup.mailLogEmpty') }}</p>
    @else
      <ul class="q-list q-log">
        @foreach ($mailLog as $line)
          <li><code>{{ $line }}</code></li>
        @endforeach
      </ul>
    @endif

    <h2 class="q-subtitle">{{ t('setup.migrationsTitle') }}</h2>
    <form method="POST" action="{{ url('/kurulum') }}">
      @csrf
      <input type="hidden" name="key" value="{{ $key }}">
      @if ($pending === null)
        <p>{{ t('setup.checkDbFail') }}</p>
      @elseif ($pending === [])
        <p>{{ t('setup.migrationsNone') }}</p>
        <x-text-link :href="href('O-01')">{{ t('setup.done') }}</x-text-link>
      @else
        <p>{{ t('setup.migrationsPending', ['count' => count($pending), 'list' => implode(', ', $pending)]) }}</p>
        <x-primary-button name="action" value="migrate">{{ t('setup.migrate') }}</x-primary-button>
      @endif
    </form>

    @if ($pending === [])
      <h2 class="q-subtitle">{{ t('setup.bootTitle') }}</h2>
      @if ($bootLog)
        <ul class="q-list">@foreach ($bootLog as $l)<li>{{ $l }}</li>@endforeach</ul>
      @endif
      @if ($booted)
        <p>{{ t('setup.bootAlready') }}</p>
      @else
        <p class="q-hint">{{ t('setup.bootIntro') }}</p>
        <form method="POST" action="{{ url('/kurulum') }}">
          @csrf
          <input type="hidden" name="key" value="{{ $key }}">
          <x-field name="email" type="email" :label="t('setup.bootEmail')" :value="$bootDefaults['email']" required autocomplete="off" />
          <x-field name="penName" :label="t('setup.bootPen')" :hint="t('setup.bootPenHint')" :value="$bootDefaults['pen_name']" required maxlength="24" />
          <x-field name="birthDate" type="date" :label="t('setup.bootBirth')" :value="$bootDefaults['birth_date']" required />
          <fieldset>
            <legend>{{ t('setup.bootExtra') }}</legend>
            @foreach ($extraRoles as $role)
              <x-check name="extraRoles[]" :value="$role" :label="t('admin.roles.role_'.$role)" />
            @endforeach
          </fieldset>
          <x-primary-button name="action" value="bootstrap">{{ t('setup.bootRun') }}</x-primary-button>
        </form>
      @endif

      @if ($super)
        <h2 class="q-subtitle" id="superadmin">{{ t('setup.superTitle') }}</h2>
        @if ($superLink)
          {{-- Bağlantı yalnızca bu yanıtta görünür; günlüğe ve e-postaya yazılmaz. --}}
          <x-field name="superLink" :label="t('admin.invites.handoverLink')" :value="$superLink" :hint="t('setup.superLinkHint')" readonly />
        @endif
        <p class="q-hint">{{ t('setup.super_'.$super['state'], ['email' => $super['email'] ?? '']) }}</p>
        @if (in_array($super['state'], ['new', 'exists', 'done'], true))
          <form method="POST" action="{{ url('/kurulum') }}">
            @csrf
            <input type="hidden" name="key" value="{{ $key }}">
            @if ($super['state'] === 'new')
              <x-field name="superPen" :label="t('setup.superPen')" :hint="t('setup.bootPenHint')" required maxlength="24" autocomplete="off" />
              <x-field name="superBirth" type="date" :label="t('setup.superBirth')" required />
            @endif
            <x-text-link :submit="true" name="action" value="superadmin">{{ t($super['state'] === 'done' ? 'setup.superNewLink' : 'setup.superRun') }}</x-text-link>
          </form>
        @endif
      @endif

      @if ($testCount !== null)
        <h2 class="q-subtitle" id="test-hesaplari">{{ t('setup.testTitle') }}</h2>
        @if ($testLog)
          <ul class="q-list">@foreach ($testLog as $l)<li>{{ $l }}</li>@endforeach</ul>
        @endif
        <p class="q-hint">{{ t('setup.testIntro', ['count' => $testCount]) }}</p>
        <p class="q-hint">{{ t($loginCode ? 'setup.testCodeOn' : 'setup.testCodeOff') }}</p>
        <form method="POST" action="{{ url('/kurulum') }}">
          @csrf
          <input type="hidden" name="key" value="{{ $key }}">
          <x-field name="testList" type="textarea" :label="t('setup.testList')" :hint="t('setup.testListHint')" required rows="6" autocomplete="off" spellcheck="false" />
          <x-text-link :submit="true" name="action" value="testaccounts">{{ t('setup.testRun') }}</x-text-link>
        </form>
        @if ($testCount > 0)
          <form method="POST" action="{{ url('/kurulum') }}">
            @csrf
            <input type="hidden" name="key" value="{{ $key }}">
            <x-field name="testConfirm" :label="t('setup.restoreConfirm', ['phrase' => t('setup.testPhrase')])" :hint="t('setup.testDeleteHint')" required autocomplete="off" />
            <x-text-link :submit="true" name="action" value="testdelete">{{ t('setup.testDelete') }}</x-text-link>
          </form>
        @endif
      @endif

      <h2 class="q-subtitle">{{ t('setup.backupTitle') }}</h2>
      <p class="q-hint">{{ t('setup.backupIntro') }}</p>
      <form method="POST" action="{{ url('/kurulum') }}">
        @csrf
        <input type="hidden" name="key" value="{{ $key }}">
        <x-text-link :submit="true" name="action" value="backup">{{ t('setup.backupNow') }}</x-text-link>
      </form>
      @if ($backups)
        <ul class="q-list">
          @foreach (array_slice($backups, 0, 10) as $b)
            <li>{{ t('setup.backupLine', ['file' => $b['name'], 'size' => number_format($b['size'] / 1048576, 1, ',', '.')]) }}</li>
          @endforeach
        </ul>
        <h3 class="q-kicker">{{ t('setup.restoreTitle') }}</h3>
        <p class="q-hint">{{ t('setup.restoreIntro', ['phrase' => t('setup.restorePhrase')]) }}</p>
        <form method="POST" action="{{ url('/kurulum') }}">
          @csrf
          <input type="hidden" name="key" value="{{ $key }}">
          <x-field name="file" type="select" :label="t('setup.restoreFile')" :options="collect($backups)->mapWithKeys(fn ($b) => [$b['name'] => $b['name']])->all()" />
          <x-field name="confirm" :label="t('setup.restoreConfirm', ['phrase' => t('setup.restorePhrase')])" required autocomplete="off" />
          <x-text-link :submit="true" name="action" value="restore">{{ t('setup.restoreRun') }}</x-text-link>
        </form>
      @else
        <p>{{ t('setup.backupNone') }}</p>
      @endif
    @endif

    <h2 class="q-subtitle">{{ t('setup.keysTitle') }}</h2>
    <p class="q-hint">{{ t('setup.keysBody') }}</p>
    <form method="POST" action="{{ url('/kurulum') }}">
      @csrf
      <input type="hidden" name="key" value="{{ $key }}">
      <p class="q-hint">{{ t('setup.rekeyIntro') }}</p>
      <x-text-link :submit="true" name="action" value="rekey">{{ t('setup.rekeyRun') }}</x-text-link>
    </form>
    <dl>
      @foreach ($suggest as $k => $v)<dt class="q-kicker">{{ $k }}</dt><dd><code>{{ $v }}</code></dd>@endforeach
    </dl>
  @endif
</div>
@endsection
