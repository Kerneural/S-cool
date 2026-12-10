@php
    $kpis = $report['kpis'];
    $series = $report['series'];
    $referrers = $report['referrers'];
    $charts = $report['charts'];
    $granularityLabel = $report['granularity'] === 'weekly' ? __('Weekly') : __('Daily');
@endphp

<!-- KPI Summary Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <!-- Gross Revenue -->
    <div class="bg-surface p-5 rounded-xl border border-line shadow-2xs flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-muted">{{ __('Gross revenue') }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 border border-amber-200">{{ __('Completed') }}</span>
            </div>
            <div class="text-2xl sm:text-3xl font-bold text-brand mt-2.5 tabular-nums break-words">
                {{ $kpis['formatted_gross_revenue'] }}
            </div>
        </div>
        <p class="mt-3 pt-2.5 border-t border-line/60 text-xs text-muted tabular-nums">
            {{ __(':count completed orders in period', ['count' => number_format($kpis['completed_orders'])]) }}
        </p>
    </div>

    <!-- Total Traffic -->
    <div class="bg-surface p-5 rounded-xl border border-line shadow-2xs flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-muted">{{ __('Page traffic') }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-sky-50 text-sky-700 border border-sky-200">{{ $granularityLabel }}</span>
            </div>
            <div class="text-2xl sm:text-3xl font-bold text-ink mt-2.5 tabular-nums">
                {{ number_format($kpis['total_visits']) }}
            </div>
        </div>
        <p class="mt-3 pt-2.5 border-t border-line/60 text-xs text-muted tabular-nums">
            {{ __(':count from external referrers', ['count' => number_format($kpis['external_visits'])]) }}
        </p>
    </div>

    <!-- Free Community Members -->
    <div class="bg-surface p-5 rounded-xl border border-line shadow-2xs flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-muted">{{ __('Free community members') }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-brand-soft text-brand border border-brand/20">{{ __('Free') }}</span>
            </div>
            <div class="text-2xl sm:text-3xl font-bold text-ink mt-2.5 tabular-nums">
                +{{ number_format($kpis['new_free_members']) }}
            </div>
        </div>
        <p class="mt-3 pt-2.5 border-t border-line/60 text-xs text-muted tabular-nums">
            {{ __(':count active total', ['count' => number_format($kpis['active_free_members_total'])]) }}
        </p>
    </div>

    <!-- Paid Course Students -->
    <div class="bg-surface p-5 rounded-xl border border-line shadow-2xs flex flex-col justify-between">
        <div>
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold text-muted">{{ __('Paid course students') }}</span>
                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">{{ __('Paid') }}</span>
            </div>
            <div class="text-2xl sm:text-3xl font-bold text-ink mt-2.5 tabular-nums">
                +{{ number_format($kpis['new_paid_students']) }}
            </div>
        </div>
        <p class="mt-3 pt-2.5 border-t border-line/60 text-xs text-muted tabular-nums">
            {{ __(':count enrolled total', ['count' => number_format($kpis['paid_students_total'])]) }}
        </p>
    </div>
</div>

<!-- Primary Charts Grid -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
    <!-- 1. Traffic Line Chart -->
    <section class="bg-surface p-5 sm:p-6 rounded-xl border border-line shadow-2xs min-w-0">
        <div class="flex flex-wrap items-start justify-between gap-2 mb-4">
            <div>
                <h2 class="text-base sm:text-lg font-semibold text-ink">
                    {{ __('Traffic Trend') }}
                </h2>
                <p class="text-xs text-muted mt-0.5">
                    {{ __('Total visits compared with external referrer arrivals (:granularity).', ['granularity' => strtolower($granularityLabel)]) }}
                </p>
            </div>
            <div class="flex items-center gap-3 text-xs text-muted">
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-full bg-brand shrink-0"></span>
                    {{ __('All visits') }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-full bg-sky-600 shrink-0"></span>
                    {{ __('External') }}
                </span>
            </div>
        </div>

        @php $trafficChart = $charts['traffic']; @endphp
        <div class="w-full overflow-hidden">
            <svg viewBox="0 0 {{ $trafficChart['width'] }} {{ $trafficChart['height'] }}"
                 class="w-full h-auto block"
                 role="img"
                 aria-label="{{ __('Traffic trend line chart') }}">
                <!-- Horizontal grid lines & Y-axis ticks -->
                @foreach ($trafficChart['yTicks'] as $tick)
                    <line x1="{{ $trafficChart['padLeft'] }}" y1="{{ $tick['y'] }}"
                          x2="{{ $trafficChart['padLeft'] + $trafficChart['plotW'] }}" y2="{{ $tick['y'] }}"
                          stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    <text x="{{ $trafficChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 4 }}"
                          text-anchor="end" fill="#64748B" font-size="11">{{ $tick['label'] }}</text>
                @endforeach

                @if ($trafficChart['areaPath'] !== '')
                    <path d="{{ $trafficChart['areaPath'] }}" fill="#0F766E" fill-opacity="0.10" />
                @endif

                @if ($trafficChart['primaryPolyline'] !== '')
                    <polyline fill="none" stroke="#0F766E" stroke-width="2.25" stroke-linejoin="round" stroke-linecap="round"
                              points="{{ $trafficChart['primaryPolyline'] }}" />
                @endif

                @if ($trafficChart['secondaryPolyline'] !== '')
                    <polyline fill="none" stroke="#0284C7" stroke-width="2" stroke-dasharray="5 3" stroke-linejoin="round" stroke-linecap="round"
                              points="{{ $trafficChart['secondaryPolyline'] }}" />
                @endif

                @foreach ($trafficChart['dots'] as $dot)
                    @if ($dot['primary'] > 0)
                        <circle cx="{{ $dot['x'] }}" cy="{{ $dot['py'] }}" r="3" fill="#0F766E">
                            <title>{{ $dot['label'] }}: {{ $dot['primary'] }} {{ __('visits') }} ({{ $dot['secondary'] }} {{ __('external') }})</title>
                        </circle>
                    @endif
                @endforeach

                <!-- X-axis labels -->
                @foreach ($trafficChart['xLabels'] as $xLabel)
                    <text x="{{ $xLabel['x'] }}" y="{{ $trafficChart['height'] - 10 }}"
                          text-anchor="middle" fill="#64748B" font-size="11">{{ $xLabel['text'] }}</text>
                @endforeach
            </svg>
        </div>
    </section>

    <!-- 2. Referral Source Distribution Donut Chart -->
    <section class="bg-surface p-5 sm:p-6 rounded-xl border border-line shadow-2xs min-w-0">
        <div class="mb-4">
            <h2 class="text-base sm:text-lg font-semibold text-ink">
                {{ __('Referral Sources') }}
            </h2>
            <p class="text-xs text-muted mt-0.5">
                {{ __('Distribution of external referrer domains, internal navigation, and direct visits.') }}
            </p>
        </div>

        @php $donut = $charts['referrers']; @endphp
        @if (empty($donut['segments']))
            <div class="flex flex-col items-center justify-center py-10 text-center text-muted">
                <svg class="w-10 h-10 text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z" />
                </svg>
                <p class="text-sm font-medium">{{ __('No traffic data recorded in this period yet.') }}</p>
            </div>
        @else
            <div class="flex flex-col sm:flex-row items-center gap-6">
                <div class="shrink-0">
                    <svg viewBox="0 0 180 180" class="w-44 h-44 block" role="img" aria-label="{{ __('Referral source distribution chart') }}">
                        <circle cx="90" cy="90" r="{{ $donut['radius'] }}" fill="none" stroke="#F1F5F9" stroke-width="24" />
                        <g transform="rotate(-90 90 90)">
                            @foreach ($donut['segments'] as $seg)
                                <circle cx="90" cy="90" r="{{ $donut['radius'] }}"
                                        fill="none"
                                        stroke="{{ $seg['color'] }}"
                                        stroke-width="24"
                                        stroke-dasharray="{{ $seg['dashArray'] }}"
                                        stroke-dashoffset="{{ $seg['dashOffset'] }}">
                                    <title>{{ $seg['label'] }}: {{ number_format($seg['visits']) }} ({{ $seg['percentage'] }}%)</title>
                                </circle>
                            @endforeach
                        </g>
                        <text x="90" y="86" text-anchor="middle" fill="#0F172A" font-size="18" font-weight="700">
                            {{ number_format($kpis['total_visits']) }}
                        </text>
                        <text x="90" y="104" text-anchor="middle" fill="#64748B" font-size="11">
                            {{ __('Visits') }}
                        </text>
                    </svg>
                </div>

                <ul class="w-full min-w-0 space-y-2.5 text-sm">
                    @foreach ($referrers as $source)
                        <li class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-3 h-3 rounded-sm shrink-0" style="background-color: {{ $source['color'] }};"></span>
                                <span class="truncate font-medium text-ink" title="{{ $source['label'] }}">{{ $source['label'] }}</span>
                            </div>
                            <div class="shrink-0 text-xs text-muted tabular-nums">
                                <span class="font-semibold text-ink">{{ number_format($source['visits']) }}</span>
                                <span class="ml-1">({{ $source['percentage'] }}%)</span>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <!-- 3. Gross Revenue Bar Chart -->
    <section class="bg-surface p-5 sm:p-6 rounded-xl border border-line shadow-2xs min-w-0">
        <div class="mb-4">
            <h2 class="text-base sm:text-lg font-semibold text-ink">
                {{ __('Gross Revenue') }}
            </h2>
            <p class="text-xs text-muted mt-0.5">
                {{ __('Aggregate gross sales (VND) for completed orders grouped by date.') }}
            </p>
        </div>

        @php $revenueChart = $charts['revenue']; @endphp
        <div class="w-full overflow-hidden">
            <svg viewBox="0 0 {{ $revenueChart['width'] }} {{ $revenueChart['height'] }}"
                 class="w-full h-auto block"
                 role="img"
                 aria-label="{{ __('Gross revenue bar chart') }}">
                @foreach ($revenueChart['yTicks'] as $tick)
                    <line x1="{{ $revenueChart['padLeft'] }}" y1="{{ $tick['y'] }}"
                          x2="{{ $revenueChart['padLeft'] + $revenueChart['plotW'] }}" y2="{{ $tick['y'] }}"
                          stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    <text x="{{ $revenueChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 4 }}"
                          text-anchor="end" fill="#64748B" font-size="11">{{ $tick['label'] }}</text>
                @endforeach

                @foreach ($revenueChart['bars'] as $bar)
                    @if ($bar['h'] > 0)
                        <rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}"
                              width="{{ $bar['w'] }}" height="{{ $bar['h'] }}"
                              rx="2.5" fill="#0F766E">
                            <title>{{ $bar['label'] }}: {{ number_format($bar['value'], 0, ',', '.') }} VND</title>
                        </rect>
                    @endif
                @endforeach

                @foreach ($revenueChart['xLabels'] as $xLabel)
                    <text x="{{ $xLabel['x'] }}" y="{{ $revenueChart['height'] - 10 }}"
                          text-anchor="middle" fill="#64748B" font-size="11">{{ $xLabel['text'] }}</text>
                @endforeach
            </svg>
        </div>
    </section>

    <!-- 4. Order Volume Bar Chart -->
    <section class="bg-surface p-5 sm:p-6 rounded-xl border border-line shadow-2xs min-w-0">
        <div class="mb-4">
            <h2 class="text-base sm:text-lg font-semibold text-ink">
                {{ __('Completed Order Volume') }}
            </h2>
            <p class="text-xs text-muted mt-0.5">
                {{ __('Number of completed payments recorded per period.') }}
            </p>
        </div>

        @php $ordersChart = $charts['orders']; @endphp
        <div class="w-full overflow-hidden">
            <svg viewBox="0 0 {{ $ordersChart['width'] }} {{ $ordersChart['height'] }}"
                 class="w-full h-auto block"
                 role="img"
                 aria-label="{{ __('Completed order volume bar chart') }}">
                @foreach ($ordersChart['yTicks'] as $tick)
                    <line x1="{{ $ordersChart['padLeft'] }}" y1="{{ $tick['y'] }}"
                          x2="{{ $ordersChart['padLeft'] + $ordersChart['plotW'] }}" y2="{{ $tick['y'] }}"
                          stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    <text x="{{ $ordersChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 4 }}"
                          text-anchor="end" fill="#64748B" font-size="11">{{ $tick['label'] }}</text>
                @endforeach

                @foreach ($ordersChart['bars'] as $bar)
                    @if ($bar['h'] > 0)
                        <rect x="{{ $bar['x'] }}" y="{{ $bar['y'] }}"
                              width="{{ $bar['w'] }}" height="{{ $bar['h'] }}"
                              rx="2.5" fill="#0284C7">
                            <title>{{ $bar['label'] }}: {{ number_format($bar['value']) }} {{ __('orders') }}</title>
                        </rect>
                    @endif
                @endforeach

                @foreach ($ordersChart['xLabels'] as $xLabel)
                    <text x="{{ $xLabel['x'] }}" y="{{ $ordersChart['height'] - 10 }}"
                          text-anchor="middle" fill="#64748B" font-size="11">{{ $xLabel['text'] }}</text>
                @endforeach
            </svg>
        </div>
    </section>

    <!-- 5. Member Growth: Free Members vs Paid Course Students -->
    <section class="bg-surface p-5 sm:p-6 rounded-xl border border-line shadow-2xs min-w-0 lg:col-span-2">
        <div class="flex flex-wrap items-start justify-between gap-2 mb-4">
            <div>
                <h2 class="text-base sm:text-lg font-semibold text-ink">
                    {{ __('Member Growth: Free Members vs Paid Course Students') }}
                </h2>
                <p class="text-xs text-muted mt-0.5">
                    {{ __('New active community members without paid course entitlements compared with newly enrolled paid course students.') }}
                </p>
            </div>
            <div class="flex items-center gap-4 text-xs text-muted">
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-sm bg-brand shrink-0"></span>
                    {{ __('Free community members') }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="w-2.5 h-2.5 rounded-sm bg-amber-600 shrink-0"></span>
                    {{ __('Paid course students') }}
                </span>
            </div>
        </div>

        @php $membersChart = $charts['members']; @endphp
        <div class="w-full overflow-hidden">
            <svg viewBox="0 0 {{ $membersChart['width'] }} {{ $membersChart['height'] }}"
                 class="w-full h-auto block"
                 role="img"
                 aria-label="{{ __('Member growth chart comparing free community members and paid course students') }}">
                @foreach ($membersChart['yTicks'] as $tick)
                    <line x1="{{ $membersChart['padLeft'] }}" y1="{{ $tick['y'] }}"
                          x2="{{ $membersChart['padLeft'] + $membersChart['plotW'] }}" y2="{{ $tick['y'] }}"
                          stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3 3" />
                    <text x="{{ $membersChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 4 }}"
                          text-anchor="end" fill="#64748B" font-size="11">{{ $tick['label'] }}</text>
                @endforeach

                @foreach ($membersChart['groups'] as $grp)
                    @if ($grp['h1'] > 0)
                        <rect x="{{ $grp['x1'] }}" y="{{ $grp['y1'] }}"
                              width="{{ $grp['w'] }}" height="{{ $grp['h1'] }}"
                              rx="2" fill="#0F766E">
                            <title>{{ $grp['label'] }} — {{ __('Free community members') }}: {{ $grp['v1'] }}</title>
                        </rect>
                    @endif
                    @if ($grp['h2'] > 0)
                        <rect x="{{ $grp['x2'] }}" y="{{ $grp['y2'] }}"
                              width="{{ $grp['w'] }}" height="{{ $grp['h2'] }}"
                              rx="2" fill="#D97706">
                            <title>{{ $grp['label'] }} — {{ __('Paid course students') }}: {{ $grp['v2'] }}</title>
                        </rect>
                    @endif
                @endforeach

                @foreach ($membersChart['xLabels'] as $xLabel)
                    <text x="{{ $xLabel['x'] }}" y="{{ $membersChart['height'] - 10 }}"
                          text-anchor="middle" fill="#64748B" font-size="11">{{ $xLabel['text'] }}</text>
                @endforeach
            </svg>
        </div>
    </section>
</div>

<!-- Accessible Period Breakdown Table -->
<section class="bg-surface rounded-xl border border-line shadow-2xs overflow-hidden">
    <div class="px-5 py-4 border-b border-line/60 flex flex-wrap items-center justify-between gap-2">
        <div>
            <h2 class="text-base font-semibold text-ink">{{ __('Period Breakdown') }}</h2>
            <p class="text-xs text-muted">{{ __('Exact aggregated figures for each interval in UTC.') }}</p>
        </div>
        <span class="text-xs text-muted tabular-nums">{{ count($series) }} {{ $report['granularity'] === 'weekly' ? __('weeks') : __('days') }}</span>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-line/60 text-sm">
            <thead class="bg-slate-50/80 text-xs font-semibold text-muted">
                <tr>
                    <th scope="col" class="px-4 py-3 text-left whitespace-nowrap">{{ __('Interval') }}</th>
                    <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">{{ __('Visits') }}</th>
                    <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">{{ __('External') }}</th>
                    <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">{{ __('Free members') }}</th>
                    <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">{{ __('Paid students') }}</th>
                    <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">{{ __('Completed orders') }}</th>
                    <th scope="col" class="px-4 py-3 text-right whitespace-nowrap">{{ __('Gross revenue') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line/50 tabular-nums">
                @foreach (array_reverse($series) as $row)
                    <tr class="hover:bg-slate-50/60 transition-colors">
                        <td class="px-4 py-2.5 text-ink font-medium whitespace-nowrap font-mono text-xs">{{ $row['label'] }}</td>
                        <td class="px-4 py-2.5 text-right text-ink">{{ number_format($row['visits']) }}</td>
                        <td class="px-4 py-2.5 text-right text-muted">{{ number_format($row['external_visits']) }}</td>
                        <td class="px-4 py-2.5 text-right text-ink">{{ number_format($row['free_members']) }}</td>
                        <td class="px-4 py-2.5 text-right text-amber-700 font-medium">{{ number_format($row['paid_students']) }}</td>
                        <td class="px-4 py-2.5 text-right text-ink">{{ number_format($row['order_count']) }}</td>
                        <td class="px-4 py-2.5 text-right font-semibold text-brand whitespace-nowrap">{{ number_format($row['gross_revenue'], 0, ',', '.') }} VND</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
