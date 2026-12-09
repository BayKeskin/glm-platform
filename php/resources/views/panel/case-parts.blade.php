{{-- Kurul ve itiraz ekranlarının ortak parçaları (CaseParts.tsx): tarama raporu özeti ve ilgili metin. --}}
@if ($withReport ?? true)
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.common.report') }}</h2>
    @if (! $report)
      <p class="s-warn">{{ t('panel.common.noReport') }}</p>
    @else
      <p class="s-actions">
        <x-status-label :kind="in_array($report['flag'], ['green', 'yellow', 'red'], true) ? $report['flag'] : 'secondary'">{{ t('review.flag.'.$report['flag']) }}</x-status-label>
        @if ($report['note'])<span class="s-small">{{ $report['note'] }}</span>@endif
      </p>
      @if ($report['findings'])
        <ul class="s-list">
          @foreach ($report['findings'] as $f)
            <li class="s-item"><span class="s-item-main">{{ t('review.category.'.$f['category']) }} · {{ t('review.severity.'.$f['severity']) }}: {{ $f['explanation'] ?? '' }}</span></li>
          @endforeach
        </ul>
      @endif
      @if (($report['similarityMax'] ?? null) !== null)<p class="s-small">{{ t('panel.common.similarity', ['pct' => (int) round($report['similarityMax'] * 100)]) }}</p>@endif
      @if ($report['aiLikelihood'] !== null)<p class="s-small">{{ t('panel.common.aiLikelihood', ['pct' => (int) round($report['aiLikelihood'] * 100)]) }}</p>@endif
    @endif
  </section>
@endif
@if ($text)
  <section class="s-section">
    <h2 class="s-heading">{{ t('panel.common.text') }}</h2>
    @foreach (preg_split('/\n{2,}/', $text) as $p)<p class="s-text">{{ $p }}</p>@endforeach
  </section>
@endif
