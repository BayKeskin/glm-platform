{{-- Profilin ortak alanları (H-08 ve H-12): içerik dilleri ve ilgi alanları. --}}
<x-group name="contentLanguages" :legend="$langLegend">
  @foreach ($data['languages'] as $l)
    <x-check name="lang[]" :value="$l['code']" :label="$l['name']"
      :checked="$acc['contentLanguages'] ? in_array($l['code'], $acc['contentLanguages'], true) : $l['code'] === $acc['uiLanguage']" />
  @endforeach
</x-group>
<x-group name="interestGenres" :legend="$genreLegend">
  @foreach (\App\Support\Taxonomy::CORNER_GENRE as $corner => $genre)
    <x-check name="genre[]" :value="$genre" :label="t('corner.'.$corner)" :checked="in_array($genre, $acc['interestGenres'], true)" />
  @endforeach
</x-group>
