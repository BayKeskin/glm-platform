{{-- Yönetim ekranlarının ortak başı: ana sayfaya dönüş, başlık ve kayıt bildirimi. --}}
@include('panel.crumbs', ['items' => [[t('admin.toHome'), href('K-01')]]])
<h1 class="s-title">{{ $title }}</h1>
@if (! empty($saved))<p class="s-warn" role="status">{{ t('admin.saved') }}</p>@endif
<x-form-error name="page"/>
