{{-- K-06 Roller ve görevler. Sıra (Hocam, 2026-12-11): önce rol tanımları, sonra kayıtlı hesaba rol verme, sonra ekip daveti;
     ardından görevliler, doğrulama bekleyenler, öğretmenler. Rol seçimi yalnızca tanımlı rollerden (göç 0009). --}}
@php
  $date = fn ($x) => \App\Support\Fmt::dateTime($x, 'd MMMM y');
  $roleNames = collect($d['definitions'])->mapWithKeys(fn ($x) => [$x['code'] => $x['name']])->all();
  $roleName = fn ($c) => $roleNames[$c] ?? $c;
  // Üstad ve koordinatör rolünü yalnızca koordinatör verir; Üstad'ın listesinde görünmez.
  $roleOptions = collect($roleNames)->reject(fn ($n, $c) => in_array($c, \App\Modules\Admin\RolesService::COORDINATOR_ONLY, true) && ! $d['canGrantUstad'])->all();
  $tagNames = array_values($d['tags']);
  $pendingInst = array_values(array_filter($d['pending'], fn ($p) => $p['kind'] !== 'teacher'));
  $base = href('K-06');
@endphp
@extends('layouts.app', ['title' => t('admin.roles.metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'scripts' => ['tags'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t('admin.roles.title')])
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.roles.definitionsTitle') }}</h2>
  <p class="s-small">{{ t('admin.roles.definitionsIntro') }}</p>
  <ul class="ad-defs">
    @foreach ($d['definitions'] as $def)
      <li><span class="s-text">{{ $def['name'] }}</span>
        <span class="s-small">{{ t('admin.roles.people', ['n' => $def['people']]) }}@unless ($def['system']) · {{ t('admin.roles.custom') }}@endunless</span></li>
    @endforeach
  </ul>
  <x-form :action="$base.'/rol-ekle'" name="define" :submit="t('admin.roles.defineSubmit')" submit-as-link>
    <x-field name="roleName" :label="t('admin.roles.defineName').' *'" :help="t('admin.roles.defineHelp')" maxlength="80" autocomplete="off"/>
  </x-form>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.roles.grantTitle') }}</h2>
  <p class="s-small">{{ t('admin.roles.grantIntro') }}</p>
  <x-form :action="$base.'/ver'" name="grant" :submit="t('admin.roles.grant')">
    <x-field name="penName" :label="t('admin.roles.penName').' *'" maxlength="60"/>
    <x-field name="role" type="select" :label="t('admin.roles.role').' *'" :options="['' => t('admin.roles.rolePick')] + $roleOptions"/>
    <x-field name="languageCode" :label="t('admin.roles.language')" :help="t('admin.roles.languageHelp')" value="tr" maxlength="8"/>
    <x-field name="specialties" :label="t('admin.roles.specialties')" :help="t('admin.roles.specialtiesHelp')" maxlength="400"
      list="specialty-tags" :data-tags="json_encode($tagNames, JSON_UNESCAPED_UNICODE)" :data-new-label="t('admin.roles.newTag')"/>
    <datalist id="specialty-tags">@foreach ($tagNames as $tag)<option value="{{ $tag }}"></option>@endforeach</datalist>
    <x-check name="seasonScoped" :label="t('admin.roles.seasonScoped')" :checked="true"/>
    <x-field name="validUntil" type="datetime-local" :label="t('admin.roles.validUntil')"/>
    <x-check name="moveWorksOutOfContest" :label="t('admin.roles.moveWorks')"/>
  </x-form>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.invites.title') }}</h2>
  <p class="s-small">{{ $invites['inviteOnly'] ? t('admin.invites.modeInvite', ['days' => $invites['days']]) : t('admin.invites.modeOpen') }}</p>
  @if ($invites['items'])
    <ul class="ad-plain">
      @foreach ($invites['items'] as $i)
        <li class="ad-item">
          <span class="s-text">{{ $i['email'] }}@if ($i['note']) · {{ $i['note'] }}@endif</span>
          <span class="s-small">{{ t('admin.invites.line', ['by' => $i['by'] ?? '—', 'at' => $date($i['createdAt']), 'until' => $date($i['expiresAt'])]) }}
            <x-status-label :kind="$i['state'] === 'used' ? 'green' : ($i['state'] === 'open' ? 'yellow' : 'secondary')">{{ t('admin.invites.state_'.$i['state']) }}</x-status-label></span>
          @if ($i['role'])
            <span class="s-small">{{ $i['roleLanguage'] ? t('admin.invites.roleLineLang', ['role' => $roleName($i['role']), 'language' => $i['roleLanguage']]) : t('admin.invites.roleLine', ['role' => $roleName($i['role'])]) }}
              @if ($i['roleGranted'])<x-status-label kind="green">{{ t('admin.invites.roleGranted') }}</x-status-label>
              @elseif ($i['roleError'])<x-status-label kind="red">{{ t('admin.invites.roleFailed', ['reason' => $i['roleError']]) }}</x-status-label>
              @elseif ($i['state'] === 'open' || $i['state'] === 'used')<x-status-label kind="yellow">{{ t('admin.invites.roleWaiting') }}</x-status-label>@endif
            </span>
          @endif
          @if ($i['state'] === 'open')
            <x-confirm-action :action="$base.'/davet-iptal'" :label="t('admin.invites.revoke')" :consequence="t('admin.invites.revokeConsequence', ['email' => $i['email']])" :confirm="t('admin.invites.revokeConfirm')" :cancel="t('admin.cancel')">
              <input type="hidden" name="inviteId" value="{{ $i['id'] }}">
            </x-confirm-action>
          @endif
        </li>
      @endforeach
    </ul>
  @else
    <p class="s-small">{{ t('admin.invites.empty') }}</p>
  @endif
  <x-form :action="$base.'/davet'" name="invite" :submit="t('admin.invites.send')" submit-as-link>
    <x-field name="email" type="email" :label="t('admin.invites.email').' *'" maxlength="191" autocomplete="off"/>
    <x-field name="note" :label="t('admin.invites.note')" :help="t('admin.invites.noteHelp')" maxlength="200"/>
    <x-field name="role" type="select" :label="t('admin.invites.role')" :help="t('admin.invites.roleHelp')"
      :options="['' => t('admin.invites.roleNone')] + $roleOptions"/>
    <x-field name="languageCode" :label="t('admin.invites.language')" :help="t('admin.invites.languageHelp')" value="tr" maxlength="8"/>
    <x-check name="seasonScoped" :label="t('admin.invites.seasonScoped')" :checked="true"/>
  </x-form>
</section>
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.roles.listTitle') }}</h2>
  <ul class="ad-plain">
    @foreach ($d['items'] as $x)
      <li class="ad-item">
        <span class="s-text">{{ t('admin.roles.line', ['who' => $x['penName'], 'role' => $roleName($x['role'])]) }}@if ($x['languageCode']) · {{ $x['languageCode'] }}@endif @if ($x['seasonYear']) · {{ $x['seasonYear'] }}@endif @if ($x['specialties']) · {{ implode(', ', \App\Modules\Admin\RoleCatalog::tagNames($x['specialties'], $d['tags'])) }}@endif</span>
        <span class="s-small">{{ t('admin.roles.since', ['at' => $date($x['validFrom'])]) }}@if ($x['validUntil']) {{ t('admin.roles.until', ['at' => $date($x['validUntil'])]) }}@endif
          <x-status-label :kind="$x['twoFactor'] ? 'green' : 'yellow'">{{ $x['twoFactor'] ? t('admin.roles.twoFactorOn') : t('admin.roles.twoFactorOff') }}</x-status-label></span>
        @if (! in_array($x['role'], \App\Modules\Admin\RolesService::COORDINATOR_ONLY, true) || $d['canGrantUstad'])
          <x-confirm-action :action="$base.'/kaldir'" :label="t('admin.roles.revoke')" :consequence="t('admin.roles.revokeConsequence', ['who' => $x['penName']])" :confirm="t('admin.roles.revokeConfirm')" :cancel="t('admin.cancel')">
            <input type="hidden" name="roleId" value="{{ $x['id'] }}">
            <x-field name="reason" :label="t('admin.roles.reason').' *'" maxlength="500"/>
          </x-confirm-action>
        @endif
      </li>
    @endforeach
  </ul>
</section>
@if ($pendingInst)
  <section class="s-section">
    <h2 class="s-heading">{{ t('admin.roles.pendingTitle') }}</h2>
    <ul class="ad-plain">
      @foreach ($pendingInst as $p)
        <li class="ad-item"><span class="s-text">{{ t('admin.roles.pending_'.$p['kind'], ['name' => $p['name'], 'who' => $p['who'] ?? '']) }}</span>
          <x-post-link :action="$base.'/dogrula'" :fields="['kind' => $p['kind'], 'id' => $p['id']]">{{ t('admin.roles.verify') }}</x-post-link></li>
      @endforeach
    </ul>
  </section>
@endif
@if ($teachers)
  @php($tt = 'faz2.teachersAdmin.')
  <section class="s-section">
    <h2 class="s-heading">{{ t($tt.'title') }}</h2>
    <ul class="ad-plain">
      @foreach ($teachers as $m)
        @php($hidden = ['institutionId' => $m['institutionId'], 'accountId' => $m['accountId']])
        <li class="ad-item">
          <span class="s-text">{{ t($tt.'line', ['who' => $m['penName'], 'school' => $m['institutionName'], 'city' => $m['city'] ?? '', 'position' => $m['position'] ?? '']) }}
            <x-status-label :kind="$m['status'] === 'approved' ? 'green' : 'yellow'">{{ t($tt.'status_'.$m['status']) }}</x-status-label></span>
          <span class="s-small">@if ($m['evidenceKind']){{ t($tt.'evidence_'.$m['evidenceKind']) }}@endif {{ $m['evidence'] }}@unless ($m['institutionVerified']) · {{ t($tt.'newSchool') }}@endunless · {{ \App\Support\Fmt::dateTime($m['requestedAt'], 'd MMMM y') }}</span>
          @if ($m['status'] === 'pending')
            <span class="ad-row">
              <x-post-link :action="$base.'/ogretmen'" :fields="[...$hidden, 'action' => 'approve']">{{ t($tt.'approve') }}</x-post-link>
              <x-confirm-action :action="$base.'/ogretmen'" :label="t($tt.'reject')" :consequence="t($tt.'rejectConsequence', ['who' => $m['penName']])" :confirm="t($tt.'rejectConfirm')" :cancel="t('admin.cancel')">
                @foreach ([...$hidden, 'action' => 'reject'] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                <x-field name="reason" :label="t('admin.roles.reason')" minlength="5" maxlength="500" required/>
              </x-confirm-action>
            </span>
          @else
            <x-confirm-action :action="$base.'/ogretmen'" :label="t($tt.'end')" :consequence="t($tt.'endConsequence', ['who' => $m['penName']])" :confirm="t($tt.'endConfirm')" :cancel="t('admin.cancel')">
              @foreach ([...$hidden, 'action' => 'end'] as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
              <x-field name="reason" :label="t('admin.roles.reason')" minlength="5" maxlength="500" required/>
            </x-confirm-action>
          @endif
        </li>
      @endforeach
    </ul>
  </section>
@endif
<section class="s-section">
  <h2 class="s-heading">{{ t('admin.roles.noncompetingTitle') }}</h2>
  <x-form :action="$base.'/yarisma-disi'" name="noncompeting" :submit="t('admin.roles.noncompeting')" submit-as-link>
    <x-field name="penName" :label="t('admin.roles.penName').' *'" maxlength="60"/>
    <x-field name="reason" type="textarea" :label="t('admin.roles.reason').' *'" rows="2" maxlength="500"/>
  </x-form>
</section>
@endsection
