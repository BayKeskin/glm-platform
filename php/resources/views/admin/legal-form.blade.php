{{-- K-17 taslak formu: yeni ($edit null) ya da düzenleme. Pencere içinde kullanılır. --}}
<x-form :action="$base.'/taslak'" name="draft" :submit="t('admin.legal.saveDraft')">
  @if ($edit)<input type="hidden" name="draftId" value="{{ $edit['id'] }}">@endif
  <x-field name="kind" type="select" :label="t('admin.legal.kind').' *'" :value="$edit['kind'] ?? null" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k => t('admin.legal.kind_'.$k)])->all()"/>
  <x-field name="version" :label="t('admin.legal.version').' *'" :value="$edit['version'] ?? ''" maxlength="20"/>
  <x-field name="languageCode" :label="t('admin.legal.language').' *'" :value="$edit['languageCode'] ?? 'tr'" maxlength="8"/>
  <x-field name="regionCode" :label="t('admin.legal.region')" :value="$edit['regionCode'] ?? ''" maxlength="2" :help="t('admin.legal.regionHelp')"/>
  <x-field name="title" :label="t('admin.legal.docTitle').' *'" :value="$edit['title'] ?? ''" maxlength="120"/>
  <x-field name="body" type="textarea" :label="t('admin.legal.body').' *'" :value="$edit['body'] ?? ''" rows="10"/>
  <x-field name="effectiveFrom" type="datetime-local" :label="t('admin.legal.effective').' *'" :value="$edit ? $edit['effectiveFrom']->setTimezone(new DateTimeZone($tz))->format('Y-m-d\TH:i') : ''"/>
  <x-field name="changeSummary" type="textarea" :label="t('admin.legal.summary').' *'" :value="$edit['changeSummary'] ?? ''" rows="2" maxlength="1000"/>
</x-form>
