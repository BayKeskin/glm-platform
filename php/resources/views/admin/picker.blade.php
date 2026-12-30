{{-- Sezon seçimi (SeasonPicker.tsx): birden çok sezon varsa adları bağlantı, seçili olan sözcükle işaretli. --}}
@if (count($seasons) > 1)
<nav class="yn-row yn-picker" aria-label="{{ t('admin.picker') }}">
  @foreach ($seasons as $x)
    @if ($x['id'] === $selected)<strong>{{ t('admin.pickerCurrent', ['name' => $x['name']]) }}</strong>
    @else<x-text-link :href="href($code, [], ['sezon' => $x['id']])">{{ $x['name'] }}</x-text-link>@endif
  @endforeach
</nav>
@endif
