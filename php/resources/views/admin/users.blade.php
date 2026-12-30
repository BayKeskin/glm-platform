{{-- K-22 Kullanıcılar (Hocam, 2026-12-28): yalnızca süperadmin. Süzgeç ve liste; satır kişinin kartını açar, yeni hesap pencerede. --}}
@php
  $p = 'admin.users.';
  $f = $d['filters'];
  $to = fn (int $page) => href('K-22', [], array_filter([...$f, 'sayfa' => $page], fn ($v) => $v !== ''));
  $kind = ['active' => 'green', 'suspended' => 'red', 'closed' => 'secondary'];
  $filtered = array_filter($f) !== [];
  $parts = collect(['pending_guardian', 'pending_verification', 'suspended', 'closed'])->filter(fn ($s) => ($d['counts'][$s] ?? 0) > 0)
    ->map(fn ($s) => t($p.'sum_'.$s, ['n' => $d['counts'][$s]]))->implode(', ');
@endphp
@extends('layouts.app', ['title' => t($p.'title'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')" :saved="$saved">
  <x-slot:action>
    <x-window window="w-new" :title="t($p.'newTitle')" :sub="t($p.'newIntro')" :label="t($p.'newTitle')" kind="pri">
      <x-form :action="href('K-22').'/ekle'" name="new" :submit="t($p.'newSubmit')">
        <x-field name="email" type="email" :label="t($p.'email').' *'" maxlength="191" autocomplete="off"/>
        <x-field name="penName" :label="t($p.'penName').' *'" :help="t($p.'penHelp')" maxlength="60" autocomplete="off"/>
        <x-field name="birthDate" type="date" :label="t($p.'birthDate').' *'"/>
      </x-form>
    </x-window>
  </x-slot:action>
</x-admin-head>
<form method="GET" action="{{ href('K-22') }}" class="yn-filter" role="search">
  <x-field name="ara" type="search" :label="t($p.'search')" :value="$f['ara']" maxlength="191" autocomplete="off"/>
  <x-field name="durum" type="select" :label="t($p.'status')" :value="$f['durum']"
    :options="['' => t($p.'statusAll')] + collect(\App\Modules\Admin\UsersService::STATUSES)->mapWithKeys(fn ($s) => [$s => t($p.'status_'.$s)])->all()"/>
  <x-field name="rol" type="select" :label="t($p.'role')" :value="$f['rol']" :options="['' => t($p.'roleAll')] + $d['roleNames']"/>
  <button type="submit" class="q-outline">{{ t($p.'filter') }}</button>
</form>
<p class="yn-sum">{{ t($p.($filtered ? 'count' : 'sumAll'), ['n' => $d['total']]) }}@if ($parts) {{ $parts }}.@endif</p>
@if ($d['items'])
  <div class="yn-frame">
    <table class="yn-table is-stack">
      <thead><tr><th scope="col">{{ t($p.'penName') }}</th><th scope="col">{{ t($p.'contact') }}</th><th scope="col">{{ t($p.'roles') }}</th><th scope="col">{{ t($p.'status') }}</th><th scope="col">{{ t($p.'lastLogin') }}</th><th></th></tr></thead>
      <tbody>
        @foreach ($d['items'] as $x)
          <tr class="is-link">
            <td><a class="yn-rowlink" href="{{ href('K-22', [], ['kisi' => $x['id']]) }}">{{ $x['penName'] ?? t($p.'noPen') }}</a></td>
            <td @class(['is-empty' => ! $x['contact']])>{{ $x['contact'] ?? '—' }}</td>
            <td @class(['is-empty' => ! $x['roles']])>{{ $x['roles'] ? implode(', ', $x['roles']) : '—' }}</td>
            <td><x-status-label :kind="$kind[$x['status']] ?? 'yellow'">{{ t($p.'status_'.$x['status']) }}</x-status-label></td>
            <td data-label="{{ t($p.'lastLogin') }}">{{ $x['lastLoginAt'] ? \App\Support\Fmt::dateTime($x['lastLoginAt'], 'd MMM y') : t($p.'never') }}</td>
            <td class="yn-go"></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
  @include('admin.pages', ['page' => $d['page'], 'pages' => $d['pages'], 'to' => $to])
@endif
@endsection
