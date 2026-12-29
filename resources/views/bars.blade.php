{{-- One bar for each day or page. The table beside it holds the same numbers, so screen readers skip this. --}}
<div class="chart" aria-hidden="true">
    <div class="axis"><span>{{ number_format($chart['top']) }}</span><span>0</span></div>
    <ol class="bars">
        @foreach ($chart['bars'] as $bar)
            <li data-height="{{ $bar['height'] }}" data-tip="{{ __("flipbook::pages.statistics.{$unit}_tip", ['label' => $bar['label'], 'count' => number_format($bar['count'])]) }}"><span></span></li>
        @endforeach
    </ol>
    <div class="ends"><bdi>{{ $chart['bars'][0]['label'] ?? '' }}</bdi><bdi>{{ $chart['bars'][count($chart['bars']) - 1]['label'] ?? '' }}</bdi></div>
</div>
