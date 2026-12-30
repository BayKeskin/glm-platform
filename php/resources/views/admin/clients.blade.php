{{-- K-20 Uygulamalar ve dış anahtarlar (yalnızca Üstad). İstemci sırrı ve anahtar yalnızca oluşturulduğu anda bir kez
     gösterilir; saklanan yalnızca şifreli sır ve anahtarın özetidir. Her işlem denetim kaydına yazılır. --}}
@php
  $p = 'identity.clients.';
  $date = fn ($d) => $d ? \App\Support\Fmt::dateTime($d, 'd MMMM y') : t($p.'never');
  $scopeOpts = \App\Modules\Identity\Oidc\OidcService::SCOPES;
@endphp
@extends('layouts.app', ['title' => t($p.'metaTitle'), 'mainClass' => 's-wide', 'styles' => ['studio', 'admin'], 'noindex' => true])
@section('content')
<x-admin-head :title="t($p.'title')">
  <x-slot:action>
    <x-window window="w-new" :title="t($p.'newTitle')" :label="t($p.'newTitle')" kind="pri">
      <x-form :action="href('K-20').'/yeni'" name="create" :submit="t($p.'create')">
        <x-field name="name" :label="t($p.'name')" required maxlength="100"/>
        <x-field name="type" type="select" :label="t($p.'type')" :options="collect(\App\Modules\Identity\Oidc\OidcAdminService::TYPES)->mapWithKeys(fn ($x) => [$x => t($p.'typeLabel_'.$x)])->all()"/>
        <x-field name="redirectUris" type="textarea" :label="t($p.'redirectUris')" :help="t($p.'redirectHelp')" rows="3" maxlength="5000"/>
        <x-group name="scopes" :legend="t($p.'scopes')">
          @foreach ($scopeOpts as $s)<x-check name="scopes[]" :value="$s" :label="t('identity.scope.'.$s)" :checked="$s === 'openid'"/>@endforeach
        </x-group>
        <x-check name="allowsMinors" :label="t($p.'allowsMinors')"/>
        <p class="f-help">{{ t($p.'minorsHelp') }}</p>
      </x-form>
    </x-window>
  </x-slot:action>
  {{ t($p.'footer') }} {{ t($p.'discovery', ['url' => $d['issuer'].'/.well-known/openid-configuration']) }}
</x-admin-head>
@if ($created)
  @if ($created['kind'] === 'client' && ! $created['secret'])
    <x-notice kind="ok">{{ t($p.'createdNoSecret') }} <code class="f-reveal">{{ $created['id'] }}</code></x-notice>
  @elseif ($created['kind'] === 'client')
    <x-notice kind="ok" :title="t($p.'secretOnce')"><code class="f-reveal">{{ $created['secret'] }}</code><br>{{ t($p.'clientId', ['id' => $created['id']]) }}</x-notice>
  @else
    <x-notice kind="ok" :title="t($p.'keyOnce')"><code class="f-reveal">{{ $created['key'] }}</code></x-notice>
  @endif
@endif
@if (! $d['clients'])<p class="yn-soft">{{ t($p.'none') }}</p>@endif
@foreach ($d['clients'] as $c)
  @php($on = $c['status'] === 'active')
  <x-card :title="$c['name']">
    <x-slot:status><x-status-label :kind="$on ? 'green' : 'red'">{{ t($p.'status_'.$c['status']) }}</x-status-label></x-slot:status>
    <x-slot:actions>
      <x-act-confirm :window="'w-status-'.$c['id']" :action="href('K-20').'/durum'" :kind="$on ? 'dan' : 'sec'" :label="$on ? t($p.'suspend') : t($p.'activate')" :sub="$c['name']" :consequence="t($p.'suspendNote')" :confirm="$on ? t($p.'suspend') : t($p.'activate')" small>
        <input type="hidden" name="clientId" value="{{ $c['id'] }}"><input type="hidden" name="status" value="{{ $on ? 'suspended' : 'active' }}">
        <x-field name="reason" :label="t($p.'reason').' *'" :help="t($p.'reasonHelp')" required minlength="10" maxlength="1000"/>
      </x-act-confirm>
    </x-slot:actions>
    <dl class="yn-kv">
      <div><dt>{{ t($p.'colType') }}</dt><dd>{{ t($p.'type_'.$c['type']) }}</dd></div>
      <div><dt>{{ t($p.'colMinors') }}</dt><dd>{{ $c['allowsMinors'] ? t($p.'minorsOpen') : t($p.'minorsClosed') }}</dd></div>
      <div><dt>{{ t($p.'colGrants') }}</dt><dd>{{ $c['grants'] }}</dd></div>
      <div><dt>{{ t($p.'colScopes') }}</dt><dd>{{ implode(', ', $c['scopes']) }}</dd></div>
      <div><dt>{{ t($p.'colClientId') }}</dt><dd><code>{{ $c['id'] }}</code></dd></div>
      @if ($c['redirectUris'])<div><dt>{{ t($p.'colRedirects') }}</dt><dd>{{ implode(', ', $c['redirectUris']) }}</dd></div>@endif
    </dl>
    <div class="yn-card-head">
      <h3 class="yn-legend">{{ t($p.'keysTitle', ['app' => $c['name']]) }}</h3>
      @if ($on)
        <x-window :window="'w-key-'.$c['id']" :title="t($p.'keyCreate')" :sub="$c['name']" :label="t($p.'keyCreate')" small>
          <x-form :action="href('K-20').'/anahtar'" :name="'key-'.$c['id']" :submit="t($p.'keyCreate')">
            <input type="hidden" name="clientId" value="{{ $c['id'] }}">
            <x-group name="keyScopes" :legend="t($p.'keyScopes').' *'">
              @foreach (\App\Modules\Identity\Oidc\OidcAdminService::KEY_SCOPES as $s)<x-check name="keyScopes[]" :value="$s" :label="t($p.'keyScope_'.$s)"/>@endforeach
            </x-group>
            <x-field name="days" type="number" :label="t($p.'days').' *'" :help="t($p.'daysHelp')" value="90" min="1" max="365" required/>
          </x-form>
        </x-window>
      @endif
    </div>
    @if (! $c['keys'])<p class="yn-soft">{{ t($p.'noKeys') }}</p>@else
      <div class="yn-frame">
        <table class="yn-table is-stack">
          <thead><tr><th scope="col">{{ t($p.'colPrefix') }}</th><th scope="col">{{ t($p.'colKeyScopes') }}</th><th scope="col">{{ t($p.'colExpires') }}</th><th scope="col">{{ t($p.'colLastUsed') }}</th><th></th></tr></thead>
          <tbody>
            @foreach ($c['keys'] as $k)
              <tr>
                <td><code>{{ $k['prefix'] }}…</code>@if ($k['revokedAt']) <x-status-label kind="secondary">{{ t($p.'revoked') }}</x-status-label>@endif</td>
                <td>{{ implode(', ', array_map(fn ($s) => t($p.'keyScope_'.$s), $k['scopes'])) }}</td>
                <td data-label="{{ t($p.'colExpires') }}">{{ $date($k['expiresAt']) }}</td>
                <td data-label="{{ t($p.'colLastUsed') }}">{{ $date($k['lastUsedAt']) }}</td>
                <td class="is-acts">
                  @unless ($k['revokedAt'])
                    <x-act-confirm :window="'w-key-revoke-'.$k['id']" :action="href('K-20').'/anahtar-iptal'" :label="t($p.'keyRevokeConfirm')" :title="t($p.'keyRevoke', ['prefix' => $k['prefix']])" :sub="$c['name']" :consequence="t($p.'keyRevokeConsequence')" :confirm="t($p.'keyRevokeConfirm')" small>
                      <input type="hidden" name="keyId" value="{{ $k['id'] }}">
                    </x-act-confirm>
                  @endunless
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  </x-card>
@endforeach
@endsection
