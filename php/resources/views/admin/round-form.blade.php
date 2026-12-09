{{-- K-09 tur ayarları formu (RoundForm): açık turda yalnızca kapanış değişir. --}}
@php($p = 'admin.rounds.')
<x-form :action="href('K-09').'/tur'" :name="'round-'.$c['categoryId'].'-'.$stage" :submit="t($p.'roundSave')" submit-as-link>
  <input type="hidden" name="sezon" value="{{ $sezon }}"><input type="hidden" name="categoryId" value="{{ $c['categoryId'] }}"><input type="hidden" name="stage" value="{{ $stage }}">
  <x-field name="judgesPerWork" type="number" :label="t($p.'judgesPerWork').' *'" :help="$stage === 'final' ? t($p.'judgesPerWorkFinal') : null" min="1" max="5" :value="$r['judgesPerWork'] ?? 3"/>
  <x-field name="threshold" type="number" :label="t($p.'threshold').' *'" :help="t($p.'thresholdHelp')" min="1" max="100" :value="$r['threshold'] ?? 15"/>
  <x-field name="shortlistSize" type="number" :label="t($p.'shortlistSize').' *'" min="1" max="50" :value="$r['shortlistSize'] ?? 10"/>
  <x-field name="opensAt" type="datetime-local" :label="t($p.'opensAt').' *'" :value="$local($r['opensAt'] ?? null)"/>
  <x-field name="closesAt" type="datetime-local" :label="t($p.'closesAt').' *'" :value="$local($r['closesAt'] ?? null)"/>
</x-form>
