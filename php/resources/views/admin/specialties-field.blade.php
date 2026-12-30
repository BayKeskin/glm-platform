{{-- Uzmanlık alanları kutusu (K-06, K-21, K-22): virgülle ayrılan etiketler, tags.js önerir. Ekran 'scripts' => ['tags'] yükler.
     tags: etiket kodu => ad; name, id, value ve help isteğe bağlı. --}}
@php($fid = $id ?? 'f-specialties')
<x-field :name="$name ?? 'specialties'" :id="$fid" :label="t('admin.roles.specialties')" :help="$help ?? t('admin.roles.specialtiesHelp')" :value="$value ?? null" maxlength="400"
  :list="$fid.'-tags'" :data-tags="json_encode(array_values($tags), JSON_UNESCAPED_UNICODE)" :data-new-label="t('admin.roles.newTag')"/>
<datalist id="{{ $fid }}-tags">@foreach ($tags as $tag)<option value="{{ $tag }}"></option>@endforeach</datalist>
