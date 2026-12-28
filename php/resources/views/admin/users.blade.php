{{-- K-22 Kullanıcılar (Hocam, 2026-12-28): yalnızca süperadmin. Arama ve süzgeç, liste, yeni hesap. --}}
@php
  $p = 'admin.users.';
  $f = $d['filters'];
  $q = fn (int $page) => array_filter([...$f, 'sayfa' => $page], fn ($v) => $v !== '');
  $kind = ['active' => 'green', 'suspended' => 'red', 'closed' => 'secondary'];
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t($p.'title')])
<section class="s-section">
  <form method="GET" action="{{ href('K-22') }}" class="user-filter" role="search">
    <x-field name="ara" type="search" :label="t($p.'search')" :value="$f['ara']" maxlength="191" autocomplete="off"/>
    <x-field name="durum" type="select" :label="t($p.'status')" :value="$f['durum']"
      :options="['' => t($p.'statusAll')] + collect(\App\Modules\Admin\UsersService::STATUSES)->mapWithKeys(fn ($s) => [$s => t($p.'status_'.$s)])->all()"/>
    <x-field name="rol" type="select" :label="t($p.'role')" :value="$f['rol']" :options="['' => t($p.'roleAll')] + $d['roleNames']"/>
    <x-text-link submit>{{ t($p.'filter') }}</x-text-link>
  </form>
  <p class="s-small">{{ t($p.'count', ['n' => $d['total']]) }}</p>
  @if ($d['items'])
    <div class="user-scroll">
      <table class="s-table">
        <thead><tr><th scope="col">{{ t($p.'penName') }}</th><th scope="col">{{ t($p.'contact') }}</th><th scope="col">{{ t($p.'status') }}</th><th scope="col">{{ t($p.'roles') }}</th><th scope="col">{{ t($p.'lastLogin') }}</th></tr></thead>
        <tbody>
          @foreach ($d['items'] as $x)
            <tr>
              <td><x-text-link :href="href('K-22', [], ['kisi' => $x['id']])">{{ $x['penName'] ?? t($p.'noPen') }}</x-text-link></td>
              <td>{{ $x['contact'] ?? '—' }}</td>
              <td><x-status-label :kind="$kind[$x['status']] ?? 'yellow'">{{ t($p.'status_'.$x['status']) }}</x-status-label></td>
              <td>{{ $x['roles'] ? implode(', ', $x['roles']) : '—' }}</td>
              <td>{{ $x['lastLoginAt'] ? \App\Support\Fmt::dateTime($x['lastLoginAt'], 'd MMM y') : t($p.'never') }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    <p class="s-small">
      @if ($d['page'] > 1)<x-text-link :href="href('K-22', [], $q($d['page'] - 1))">{{ t('admin.auditLog.prev') }}</x-text-link>@endif
      {{ t('admin.auditLog.page', ['page' => $d['page'], 'pages' => $d['pages']]) }}
      @if ($d['page'] < $d['pages'])<x-text-link :href="href('K-22', [], $q($d['page'] + 1))">{{ t('admin.auditLog.next') }}</x-text-link>@endif
    </p>
  @endif
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'newTitle') }}</h2>
  <p class="s-small">{{ t($p.'newIntro') }}</p>
  <x-form :action="href('K-22').'/ekle'" name="new" :submit="t($p.'newSubmit')">
    <x-field name="email" type="email" :label="t($p.'email').' *'" maxlength="191" autocomplete="off"/>
    <x-field name="penName" :label="t($p.'penName').' *'" :help="t($p.'penHelp')" maxlength="60" autocomplete="off"/>
    <x-field name="birthDate" type="date" :label="t($p.'birthDate').' *'"/>
  </x-form>
</section>
@endsection
