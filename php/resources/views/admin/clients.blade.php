{{-- K-20 Uygulamalar ve dış anahtarlar (yalnızca Üstad). İstemci sırrı ve anahtar yalnızca oluşturulduğu anda bir kez
     gösterilir; saklanan yalnızca şifreli sır ve anahtarın özetidir. Her işlem denetim kaydına yazılır. --}}
@php
  $p = 'identity.clients.';
  $date = fn ($d) => $d ? \App\Support\Fmt::dateTime($d, 'd MMMM y') : t($p.'never');
  $scopeOpts = \App\Modules\Identity\Oidc\OidcService::SCOPES;
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
@include('admin.crumbs', ['title' => t($p.'title')])
<p class="s-small">{{ t($p.'discovery', ['url' => $d['issuer'].'/.well-known/openid-configuration']) }}</p>
<x-form-error name="page"/>
@if ($created)
  <section class="s-section" role="status">
    @if ($created['kind'] === 'client')
      @if ($created['secret'])
        <p class="s-warn">{{ t($p.'secretOnce') }}</p><p class="s-text"><code>{{ $created['secret'] }}</code></p>
        <p class="s-small">{{ t($p.'clientId', ['id' => $created['id']]) }}</p>
      @else
        <p class="s-text">{{ t($p.'createdNoSecret') }} <code>{{ $created['id'] }}</code></p>
      @endif
    @else
      <p class="s-warn">{{ t($p.'keyOnce') }}</p><p class="s-text"><code>{{ $created['key'] }}</code></p>
    @endif
  </section>
@endif
@if (! $d['clients'])<p class="s-text">{{ t($p.'none') }}</p>@endif
@foreach ($d['clients'] as $c)
  <section class="s-section">
    <h2 class="s-heading">{{ $c['name'] }} <x-status-label :kind="$c['status'] === 'active' ? 'green' : 'red'">{{ t($p.'status_'.$c['status']) }}</x-status-label></h2>
    <p class="s-small">{{ t($p.'colType') }}: {{ t($p.'type_'.$c['type']) }} · {{ t($p.'colMinors') }}: {{ $c['allowsMinors'] ? t($p.'minorsOpen') : t($p.'minorsClosed') }} · {{ t($p.'colGrants') }}: {{ $c['grants'] }}</p>
    <p class="s-small">{{ t($p.'colScopes') }}: {{ implode(', ', $c['scopes']) }}</p>
    <p class="s-small">{{ t($p.'clientId', ['id' => $c['id']]) }}</p>
    @if ($c['redirectUris'])<p class="s-small">{{ t($p.'redirects', ['list' => implode(', ', $c['redirectUris'])]) }}</p>@endif
    <x-confirm-action :action="href('K-20').'/durum'" :label="$c['status'] === 'active' ? t($p.'suspend') : t($p.'activate')" :consequence="t($p.'suspendNote')" :confirm="$c['status'] === 'active' ? t($p.'suspend') : t($p.'activate')" :cancel="t($p.'cancel')">
      <input type="hidden" name="clientId" value="{{ $c['id'] }}"><input type="hidden" name="status" value="{{ $c['status'] === 'active' ? 'suspended' : 'active' }}">
      <x-field name="reason" :label="t($p.'reason')" :help="t($p.'reasonHelp')" required minlength="10" maxlength="1000"/>
    </x-confirm-action>
    <h3 class="s-heading">{{ t($p.'keysTitle', ['app' => $c['name']]) }}</h3>
    @if (! $c['keys'])<p class="s-small">{{ t($p.'noKeys') }}</p>@else
      <table class="s-table">
        <thead><tr><th>{{ t($p.'colPrefix') }}</th><th>{{ t($p.'colKeyScopes') }}</th><th>{{ t($p.'colExpires') }}</th><th>{{ t($p.'colLastUsed') }}</th></tr></thead>
        <tbody>
          @foreach ($c['keys'] as $k)
            <tr>
              <td><code>{{ $k['prefix'] }}…</code>@if ($k['revokedAt']) <x-status-label kind="secondary">{{ t($p.'revoked') }}</x-status-label>@endif</td>
              <td>{{ implode(', ', array_map(fn ($s) => t($p.'keyScope_'.$s), $k['scopes'])) }}</td>
              <td>{{ $date($k['expiresAt']) }}</td>
              <td>{{ $date($k['lastUsedAt']) }}
                @unless ($k['revokedAt'])
                  <x-confirm-action :action="href('K-20').'/anahtar-iptal'" :label="t($p.'keyRevoke', ['prefix' => $k['prefix']])" :consequence="t($p.'keyRevokeConsequence')" :confirm="t($p.'keyRevokeConfirm')" :cancel="t($p.'cancel')">
                    <input type="hidden" name="keyId" value="{{ $k['id'] }}">
                  </x-confirm-action>
                @endunless
              </td>
            </tr>
          @endforeach
        </tbody>
      </table>
    @endif
    @if ($c['status'] === 'active')
      <x-form :action="href('K-20').'/anahtar'" :name="'key-'.$c['id']" :submit="t($p.'keyCreate')" submit-as-link>
        <input type="hidden" name="clientId" value="{{ $c['id'] }}">
        <x-group name="keyScopes" :legend="t($p.'keyScopes')">
          @foreach (\App\Modules\Identity\Oidc\OidcAdminService::KEY_SCOPES as $s)<x-check name="keyScopes[]" :value="$s" :label="t($p.'keyScope_'.$s)"/>@endforeach
        </x-group>
        <x-field name="days" type="number" :label="t($p.'days')" :help="t($p.'daysHelp')" value="90" min="1" max="365" required/>
      </x-form>
    @endif
  </section>
@endforeach
<section class="s-section">
  <h2 class="s-heading">{{ t($p.'newTitle') }}</h2>
  <x-form :action="href('K-20').'/yeni'" name="create" :submit="t($p.'create')">
    <x-field name="name" :label="t($p.'name')" required maxlength="100"/>
    <x-field name="type" type="select" :label="t($p.'type')" :options="collect(\App\Modules\Identity\Oidc\OidcAdminService::TYPES)->mapWithKeys(fn ($x) => [$x => t($p.'typeLabel_'.$x)])->all()"/>
    <x-field name="redirectUris" type="textarea" :label="t($p.'redirectUris')" :help="t($p.'redirectHelp')" rows="3" maxlength="5000"/>
    <x-group name="scopes" :legend="t($p.'scopes')">
      @foreach ($scopeOpts as $s)<x-check name="scopes[]" :value="$s" :label="t('identity.scope.'.$s)" :checked="$s === 'openid'"/>@endforeach
    </x-group>
    <x-check name="allowsMinors" :label="t($p.'allowsMinors')"/>
    <p class="s-small">{{ t($p.'minorsHelp') }}</p>
  </x-form>
</section>
<p class="s-small">{{ t($p.'footer') }}</p>
@endsection
