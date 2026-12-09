{{-- S-19 Ortak yazarlar ve paylar. Bir eseri en çok üç kişi yazar; eser tek puan alır, ödül paylara göre bölünür. Paylar
     ilk gönderimde kilitlenir; sonrasını yalnızca koordinatör gerekçeyle değiştirir (K-11). --}}
@php
  $p = 'coauthor.';
  $pct = fn ($bp) => rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',');
  $lead = collect($d['rows'])->firstWhere('isLead', true);
  $others = array_values(array_filter($d['rows'], fn ($r) => ! $r['isLead']));
  $statusKind = fn ($s) => $s === 'accepted' ? 'green' : 'yellow';
  $roleOpts = collect(\App\Modules\Works\ContributorsService::ROLES)->mapWithKeys(fn ($r) => [$r => t($p.'role_'.$r)])->all();
  $myRoles = collect($d['roles'])->mapWithKeys(fn ($r) => [$r => t($p.'role_'.$r)])->all();
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('studio.crumbs', ['items' => [[t($p.'toStudio'), href('S-01')], ...($d['isLead'] ? [[t($p.'toWork'), href('S-03', ['workId' => $d['workId']])]] : [[t('coauthor.toInvitations'), href('S-20')]])]])
<x-kicker>{{ $d['workTitle'] }}</x-kicker>
<h1 class="s-title">{{ t($p.'title') }}</h1>
<p class="s-lede">{{ t($p.'lede') }}</p>
<x-form-error name="page"/>
@if (! $d['rows'])
  <p class="s-text">{{ t($p.'solo') }}</p>
@else
  <table class="s-table">
    <thead><tr><th>{{ t($p.'colPen') }}</th><th>{{ t($p.'colRole') }}</th><th>{{ t($p.'colShare') }}</th><th>{{ t($p.'colStatus') }}</th></tr></thead>
    <tbody>
      @foreach ($d['rows'] as $row)
        <tr>
          <td>{{ $row['isMe'] ? t($p.'you', ['pen' => $row['penName']]) : $row['penName'] }}@if ($row['isLead']) · {{ t($p.'lead') }}@endif</td>
          <td>{{ t($p.'role_'.$row['role']) }}</td>
          <td>{{ t($p.'share', ['value' => $pct($row['shareBp'])]) }}</td>
          <td><x-status-label :kind="$statusKind($row['status'])">{{ t($p.'status_'.$row['status']) }}</x-status-label></td>
        </tr>
      @endforeach
    </tbody>
  </table>
  @if ($d['locked'])<p class="s-warn">{{ t($p.'locked') }}</p>
  @elseif ($d['ready'])<p class="s-small" role="status">{{ t($p.'ready') }}</p>
  @elseif ($others)<p class="s-warn">{{ t($p.'notReady') }}</p>@endif
@endif
@if (! $d['isLead'])
  <p class="s-small">{{ t($p.'notLead') }}</p>
@elseif (! $d['locked'])
  @if ($others)
    <section class="s-section">
      <h2 class="s-heading">{{ t($p.'sharesTitle') }}</h2>
      <x-form :action="href('S-19', ['workId' => $d['workId']]).'/paylar'" name="shares" :submit="t($p.'sharesSave')" submit-as-link>
        @foreach ($others as $row)
          <x-field :name="'share_'.$row['accountId']" type="number" :label="t($p.'shareField', ['pen' => $row['penName']])" :value="$row['shareBp'] / 100" min="0" max="99.99" step="0.01" required/>
        @endforeach
        <p class="s-small">{{ t($p.'leadShare', ['value' => $pct($lead['shareBp'] ?? 10000)]) }} {{ t($p.'sharesHelp') }}</p>
      </x-form>
      @foreach ($others as $row)
        <x-confirm-action :action="href('S-19', ['workId' => $d['workId']]).'/cikar'" :label="t($p.'remove', ['pen' => $row['penName']])" :consequence="t($p.'removeConsequence', ['pen' => $row['penName']])" :confirm="t($p.'removeConfirm')" :cancel="t($p.'cancel')">
          <input type="hidden" name="accountId" value="{{ $row['accountId'] }}">
        </x-confirm-action>
      @endforeach
    </section>
  @endif
  <section class="s-section">
    <h2 class="s-heading">{{ t($p.'inviteTitle') }}</h2>
    @if (! $d['canInvite'])
      <p class="s-text">{{ t($p.'full') }}</p>
    @else
      <x-form :action="href('S-19', ['workId' => $d['workId']]).'/davet'" name="invite" :submit="t($p.'invite')">
        <x-field name="penName" :label="t($p.'penName')" required maxlength="40" autocomplete="off"/>
        <x-field name="role" type="select" :label="t($p.'role')" :options="$roleOpts"/>
        <x-field name="share" type="number" :label="t($p.'shareInvite')" min="0" max="99.99" step="0.01" required/>
        @if (! $lead)<x-field name="leadRole" type="select" :label="t($p.'leadRole')" :options="$myRoles ?: $roleOpts"/>@endif
        <p class="s-small">{{ t($p.'inviteHelp') }}</p>
      </x-form>
    @endif
  </section>
@endif
@endsection
