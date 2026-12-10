{{--
    Inline SVG bar chart of daily net revenue (bar) and gross profit (inner bar).
    Expects $series (list of ['date','revenue','profit']), $from, $to (Y-m-d).
--}}
@php
    $byDay = collect($series)->keyBy('date');
    $days = [];
    $cursor = \Carbon\CarbonImmutable::parse($from);
    $end = \Carbon\CarbonImmutable::parse($to);
    while ($cursor <= $end) {
        $key = $cursor->toDateString();
        $row = $byDay->get($key);
        $days[] = ['date' => $key, 'revenue' => (float) ($row['revenue'] ?? 0), 'profit' => (float) ($row['profit'] ?? 0)];
        $cursor = $cursor->addDay();
    }
    $max = max(1.0, ...array_map(fn ($d) => max($d['revenue'], $d['profit'], 0), $days));
    $count = max(count($days), 1);
    $width = 1000;
    $height = 220;
    $slot = $width / $count;
    $barWidth = max($slot * 0.7, 1);
@endphp
<svg viewBox="0 0 {{ $width }} {{ $height + 4 }}" class="w-100" role="img" aria-label="Biểu đồ doanh thu và lợi nhuận gộp theo ngày" preserveAspectRatio="none" style="height: 240px">
    <line x1="0" y1="{{ $height }}" x2="{{ $width }}" y2="{{ $height }}" stroke="#e5e7eb" />
    @foreach ($days as $i => $d)
        @php
            $x = $i * $slot + ($slot - $barWidth) / 2;
            $hr = $d['revenue'] > 0 ? max($d['revenue'] / $max * ($height - 6), 1) : 0;
            $hp = $d['profit'] > 0 ? max($d['profit'] / $max * ($height - 6), 1) : 0;
        @endphp
        <g>
            <title>{{ \Carbon\CarbonImmutable::parse($d['date'])->format('d/m/Y') }}: doanh thu {{ \App\Shared\Money\Money::fromDecimal((string) $d['revenue'])->format() }}, lợi nhuận gộp {{ \App\Shared\Money\Money::fromDecimal((string) $d['profit'])->format() }}</title>
            @if ($hr > 0)
                <rect x="{{ round($x, 2) }}" y="{{ round($height - $hr, 2) }}" width="{{ round($barWidth, 2) }}" height="{{ round($hr, 2) }}" fill="#064c50" rx="1" />
            @endif
            @if ($hp > 0)
                <rect x="{{ round($x + $barWidth * 0.25, 2) }}" y="{{ round($height - $hp, 2) }}" width="{{ round($barWidth * 0.5, 2) }}" height="{{ round($hp, 2) }}" fill="#bdeb69" rx="1" />
            @endif
        </g>
    @endforeach
</svg>
<div class="d-flex justify-content-between text-secondary small mt-1">
    <span>{{ \Carbon\CarbonImmutable::parse($from)->format('d/m/Y') }}</span>
    <span><span class="badge" style="background:#064c50">&nbsp;</span> Doanh thu thuần &nbsp; <span class="badge" style="background:#bdeb69">&nbsp;</span> Lợi nhuận gộp</span>
    <span>{{ \Carbon\CarbonImmutable::parse($to)->format('d/m/Y') }}</span>
</div>
