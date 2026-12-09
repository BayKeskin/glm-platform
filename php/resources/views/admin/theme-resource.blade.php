{{-- Tema kaynağı formu (ekleme ya da düzenleme). --}}
<x-form :action="href('K-03').'/kaynak'" :name="$form" :submit="t('admin.theme.saveResource')" submit-as-link>
  <input type="hidden" name="seasonId" value="{{ $id }}"><input type="hidden" name="language" value="{{ $lang }}">
  @if ($r)<input type="hidden" name="resourceId" value="{{ $r['id'] }}">@endif
  <x-field name="kind" type="select" :label="t('admin.theme.kind').' *'" :value="$r['kind'] ?? null" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k => t('admin.theme.kind_'.$k)])->all()"/>
  <x-field name="title" :label="t('admin.theme.resTitle').' *'" :value="$r['title'] ?? ''" maxlength="120"/>
  <x-field name="body" type="textarea" :label="t('admin.theme.resBody').' *'" :value="$r['body'] ?? ''" rows="4" maxlength="8000"/>
  <x-field name="genreCode" type="select" :label="t('admin.theme.genre')" :value="$r['genreCode'] ?? ''" :options="['' => t('admin.theme.any'), ...collect($genres)->mapWithKeys(fn ($g) => [$g => t('review.genre.'.$g)])->all()]"/>
  <x-field name="levelCode" type="select" :label="t('admin.theme.level')" :value="$r['levelCode'] ?? ''" :options="['' => t('admin.theme.any'), ...collect($levels)->mapWithKeys(fn ($l) => [$l => t('review.level.'.$l)])->all()]"/>
  <x-field name="sortOrder" type="number" :label="t('admin.theme.sort')" :value="$r['sortOrder'] ?? 0"/>
</x-form>
