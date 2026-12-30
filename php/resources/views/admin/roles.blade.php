{{-- K-06 Roller ve görevler. Sıra (Hocam, 2026-12-11): önce rol tanımları, sonra kayıtlı hesaba rol verme;
     ardından görevliler. Ekibe davet ayrı sayfada (K-21), doğrulama bekleyenler, öğretmenler. Rol seçimi yalnızca tanımlı rollerden (göç 0009). --}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $roleNames = collect($d['definitions'])->mapWithKeys(fn ($x) => [$x['code'] => $x['name']])->all();
  $roleName = fn ($c) => $roleNames[$c] ?? $c;
  // Üstad ve koordinatör rolünü yalnızca koordinatör verir; Üstad'ın listesinde görünmez.
  $roleOptions = collect($roleNames)->reject(fn ($n, $c) => in_array($c, \App\Modules\Admin\RolesService::COORDINATOR_ONLY, true) && ! $d['canGrantUstad'])
    ->reject(fn ($n, $c) => $c === \App\Modules\Admin\RolesService::SUPERADMIN && ! $d['canGrantSuper'])->all();
  $pendingInst = array_values(array_filter($d['pending'], fn ($p) => $p['kind'] !== 'teacher'));
  $base = href('K-06');
@endphp
@extends('layouts.app', ['title' => t('admin.roles.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'scripts' => ['tags'], 'noindex' => true])
@section('content')
<x-admin-head :title="t('admin.roles.title')" :saved="$saved">
  <x-slot:action>
    <x-window window="w-grant" :title="t('admin.roles.grantTitle')" :label="t('admin.roles.grantButton')" kind="pri">
      <x-form :action="$base.'/ver'" name="grant" :submit="t('admin.roles.grant')">
        <p class="yn-soft">{{ t('admin.roles.grantIntro') }} <x-text-link :href="href('K-21')">{{ t('admin.screen_K-21') }}</x-text-link></p>
        <x-field name="penName" :label="t('admin.roles.penName').' *'" maxlength="60" autocomplete="off"/>
        <x-field name="role" type="select" :label="t('admin.roles.role').' *'" :options="['' => t('admin.roles.rolePick')] + $roleOptions"/>
        <x-field name="languageCode" :label="t('admin.roles.language')" :help="t('admin.roles.languageHelp')" value="tr" maxlength="8"/>
        @include('admin.specialties-field', ['tags' => $d['tags']])
        <x-field name="validUntil" type="datetime-local" :label="t('admin.roles.validUntil')"/>
        <x-check name="seasonScoped" :label="t('admin.roles.seasonScoped')" :checked="true"/>
        <x-check name="moveWorksOutOfContest" :label="t('admin.roles.moveWorks')"/>
      </x-form>
    </x-window>
  </x-slot:action>
</x-admin-head>
@if ($pendingInst)
  <x-card :title="t('admin.roles.pendingTitle')">
    <ul class="yn-rows">
      @foreach ($pendingInst as $p)
        <li><div class="yn-row-main"><span class="yn-text">{{ t('admin.roles.pending_'.$p['kind'], ['name' => $p['name'], 'who' => $p['who'] ?? '']) }}</span></div>
          <x-act :action="$base.'/dogrula'" :fields="['kind' => $p['kind'], 'id' => $p['id']]" small>{{ t('admin.roles.verify') }}</x-act></li>
      @endforeach
    </ul>
  </x-card>
@endif
<x-card :title="t('admin.roles.definitionsTitle')">
  <x-slot:actions>
    <x-window window="w-define" :title="t('admin.roles.defineWindow')" :label="t('admin.roles.definePick')" small>
      <x-form :action="$base.'/rol-ekle'" name="define" :submit="t('admin.roles.defineSubmit')">
        <x-field name="roleName" :label="t('admin.roles.defineName').' *'" :help="t('admin.roles.defineHelp')" maxlength="80" autocomplete="off"/>
      </x-form>
    </x-window>
  </x-slot:actions>
  <p class="yn-soft">{{ t('admin.roles.definitionsIntro') }}</p>
  <dl class="yn-kv is-split">
    @foreach ($d['definitions'] as $def)
      <div><dt>{{ $def['name'] }}</dt>
        <dd>{{ t('admin.roles.people', ['n' => $def['people']]) }}@if ($def['members']): {{ implode(', ', $def['members']) }}@endif @unless ($def['system']) · {{ t('admin.roles.custom') }}@endunless</dd></div>
    @endforeach
  </dl>
</x-card>
<x-card :title="t('admin.roles.staffTitle')" id="gorevliler">
  <p class="yn-soft">{{ t('admin.roles.staffIntro', ['n' => count($d['staff'])]) }}</p>
  @if ($d['staff'])
    <div class="yn-frame">
      <table class="yn-table yn-staff is-stack">
        <thead><tr><th scope="col">{{ t('admin.roles.penName') }}</th><th scope="col">{{ t('admin.roles.email') }}</th><th scope="col">{{ t('admin.roles.staffRoles') }}</th></tr></thead>
        <tbody>
          @foreach ($d['staff'] as $s)
            <tr>
              <td>{{ $s['penName'] }}</td>
              <td>@if ($s['email'])<x-text-link :href="'mailto:'.$s['email']">{{ $s['email'] }}</x-text-link>@else<span class="yn-soft">{{ t('admin.roles.noEmail') }}</span>@endif</td>
              <td>{{ implode(', ', array_map($roleName, $s['roles'])) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</x-card>
<x-card :title="t('admin.roles.listTitle')">
  <ul class="yn-rows">
    @foreach ($d['items'] as $x)
      <li>
        <div class="yn-row-main">
          <span class="yn-row-title">{{ t('admin.roles.line', ['who' => $x['penName'], 'role' => $roleName($x['role'])]) }}
            <x-status-label :kind="$x['twoFactor'] ? 'green' : 'yellow'">{{ $x['twoFactor'] ? t('admin.roles.twoFactorOn') : t('admin.roles.twoFactorOff') }}</x-status-label></span>
          <span class="yn-soft">{{ t('admin.roles.since', ['at' => $date($x['validFrom'])]) }}@if ($x['validUntil']) {{ t('admin.roles.until', ['at' => $date($x['validUntil'])]) }}@endif @if ($x['languageCode']) · {{ $x['languageCode'] }}@endif @if ($x['seasonYear']) · {{ $x['seasonYear'] }}@endif @if ($x['specialties']) · {{ implode(', ', \App\Modules\Admin\RoleCatalog::tagNames($x['specialties'], $d['tags'])) }}@endif</span>
        </div>
        @if ($x['role'] === \App\Modules\Admin\RolesService::SUPERADMIN ? $d['canGrantSuper'] && $x['accountId'] !== $viewer->accountId : (! in_array($x['role'], \App\Modules\Admin\RolesService::COORDINATOR_ONLY, true) || $d['canGrantUstad']))
          <x-act-confirm :window="'w-revoke-'.$x['id']" :action="$base.'/kaldir'" :label="t('admin.roles.revoke')" :sub="$x['penName'].', '.$roleName($x['role'])" :consequence="t('admin.roles.revokeConsequence', ['who' => $x['penName']])" :confirm="t('admin.roles.revokeConfirm')" small>
            <input type="hidden" name="roleId" value="{{ $x['id'] }}">
            <x-field name="reason" :label="t('admin.roles.reason').' *'" :help="t('admin.reasonHelp')" maxlength="500"/>
          </x-act-confirm>
        @endif
      </li>
    @endforeach
  </ul>
</x-card>
@if ($teachers)
  @php($tt = 'faz2.teachersAdmin.')
  <x-card :title="t($tt.'title')">
    <ul class="yn-rows">
      @foreach ($teachers as $m)
        @php($hidden = ['institutionId' => $m['institutionId'], 'accountId' => $m['accountId']])
        @php($end = $m['status'] === 'pending' ? 'reject' : 'end')
        <li>
          <div class="yn-row-main">
            <span class="yn-row-title">{{ t($tt.'line', ['who' => $m['penName'], 'school' => $m['institutionName'], 'city' => $m['city'] ?? '', 'position' => $m['position'] ?? '']) }}
              <x-status-label :kind="$m['status'] === 'approved' ? 'green' : 'yellow'">{{ t($tt.'status_'.$m['status']) }}</x-status-label></span>
            <span class="yn-soft">@if ($m['evidenceKind']){{ t($tt.'evidence_'.$m['evidenceKind']) }}@endif {{ $m['evidence'] }}@unless ($m['institutionVerified']) · {{ t($tt.'newSchool') }}@endunless · {{ $date($m['requestedAt']) }}</span>
          </div>
          <div class="yn-acts">
            @if ($m['status'] === 'pending')<x-act :action="$base.'/ogretmen'" :fields="[...$hidden, 'action' => 'approve']" small>{{ t($tt.'approve') }}</x-act>@endif
            <x-act-confirm :window="'w-teacher-'.$m['institutionId'].'-'.$m['accountId']" :action="$base.'/ogretmen'" :label="t($tt.$end)" :sub="$m['penName'].', '.$m['institutionName']" :consequence="t($tt.$end.'Consequence', ['who' => $m['penName']])" :confirm="t($tt.$end.'Confirm')" small>
              @foreach ([...$hidden, 'action' => $end] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
              <x-field name="reason" :label="t('admin.roles.reason').' *'" minlength="5" maxlength="500" required/>
            </x-act-confirm>
          </div>
        </li>
      @endforeach
    </ul>
  </x-card>
@endif
<x-card :title="t('admin.roles.noncompetingTitle')">
  <x-slot:actions>
    <x-window window="w-noncompeting" :title="t('admin.roles.noncompetingTitle')" :label="t('admin.roles.noncompetingButton')" small>
      <x-form :action="$base.'/yarisma-disi'" name="noncompeting" :submit="t('admin.roles.noncompeting')">
        <x-field name="penName" :label="t('admin.roles.penName').' *'" maxlength="60" autocomplete="off"/>
        <x-field name="reason" type="textarea" :label="t('admin.roles.reason').' *'" :help="t('admin.reasonHelp')" rows="2" maxlength="500"/>
      </x-form>
    </x-window>
  </x-slot:actions>
  <p class="yn-soft">{{ t('admin.roles.noncompetingIntro') }}</p>
</x-card>
@endsection
