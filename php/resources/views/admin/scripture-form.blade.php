{{-- Kaynak formu (ekleme ya da yeni sürüm). --}}
<x-form :action="href('K-19').'/kaydet'" :name="$form" :submit="t('admin.scripture.save')">
  @if ($x)<input type="hidden" name="sourceId" value="{{ $x['id'] }}"><p class="yn-soft">{{ t('admin.scripture.editNote') }}</p>@endif
  <x-field name="kind" type="select" :label="t('admin.scripture.kind').' *'" :value="$x['kind'] ?? null" :options="['quran' => t('admin.scripture.kind_quran'), 'hadith' => t('admin.scripture.kind_hadith')]"/>
  <x-field name="refLabel" :label="t('admin.scripture.ref').' *'" :value="$x['refLabel'] ?? ''" maxlength="120"/>
  <x-field name="languageCode" :label="t('admin.scripture.language').' *'" :value="$x['languageCode'] ?? 'tr'" maxlength="8"/>
  <x-field name="content" type="textarea" :label="t('admin.scripture.content').' *'" :value="$x['content'] ?? ''" rows="3" maxlength="4000"/>
  <x-field name="translationSource" :label="t('admin.scripture.translation').' *'" :value="$x['translationSource'] ?? ''" maxlength="120"/>
  <x-field name="authenticity" :label="t('admin.scripture.authenticity')" :value="$x['authenticity'] ?? ''" :help="t('admin.scripture.authenticityHelp')" maxlength="500"/>
  <x-check name="unusable" :label="t('admin.scripture.unusable')" :checked="(bool) ($x['unusableReason'] ?? false)"/>
  <x-field name="unusableReason" :label="t('admin.scripture.unusableReason')" :value="$x['unusableReason'] ?? ''" maxlength="500"/>
</x-form>
