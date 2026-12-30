{{-- Liste altı sayfa geçişi. $to: sayfa numarasından adres üreten işlev. --}}
@if ($pages > 1)
<nav class="yn-acts" aria-label="{{ t('admin.auditLog.page', ['page' => $page, 'pages' => $pages]) }}">
  @if ($page > 1)<a class="q-outline is-small" href="{{ $to($page - 1) }}">{{ t('admin.auditLog.prev') }}</a>@endif
  <span class="yn-soft">{{ t('admin.auditLog.page', ['page' => $page, 'pages' => $pages]) }}</span>
  @if ($page < $pages)<a class="q-outline is-small" href="{{ $to($page + 1) }}">{{ t('admin.auditLog.next') }}</a>@endif
</nav>
@endif
