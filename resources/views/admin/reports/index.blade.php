<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <div>
                <h1 class="font-bold text-xl text-ink leading-tight">
                    {{ __('Platform Administration — Analytics & Reports') }}
                </h1>
                <p class="text-xs text-muted mt-1">
                    {{ __('Platform-wide traffic, referral sources, member growth, and gross completed revenue.') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.communities.index') }}"
                   class="inline-flex min-h-10 items-center px-3.5 py-2 rounded-lg text-xs font-semibold bg-surface border border-line text-ink hover:bg-slate-50 transition">
                    {{ __('Communities') }}
                </a>
                <a href="{{ route('admin.reports.index') }}"
                   aria-current="page"
                   class="inline-flex min-h-10 items-center px-3.5 py-2 rounded-lg text-xs font-semibold bg-brand text-white shadow-2xs transition">
                    {{ __('Analytics & Reports') }}
                </a>
            </div>
        </div>
    </x-slot>

    <div class="py-8 sm:py-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- Timeframe Selector Bar -->
            <div class="bg-surface p-5 rounded-xl border border-line shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div class="text-xs text-muted flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-ink">{{ __('Date window:') }}</span>
                    <span class="font-mono bg-slate-100 px-2 py-0.5 rounded text-ink text-[11px]">{{ $report['startUtc']->format('Y-m-d') }}</span>
                    <span>{{ __('to') }}</span>
                    <span class="font-mono bg-slate-100 px-2 py-0.5 rounded text-ink text-[11px]">{{ $report['endUtcExclusive']->copy()->subDay()->format('Y-m-d') }}</span>
                    <span>({{ __('Timezone: UTC') }})</span>
                </div>

                <nav class="flex flex-wrap items-center gap-1.5 shrink-0" aria-label="{{ __('Timeframe selector') }}">
                    @foreach (['7d' => __('7 days'), '30d' => __('30 days'), '90d' => __('3 months')] as $tfKey => $tfLabel)
                        <a href="{{ route('admin.reports.index', ['timeframe' => $tfKey]) }}"
                           @if ($report['timeframe'] === $tfKey) aria-current="page" @endif
                           class="inline-flex min-h-10 items-center px-3.5 py-2 rounded-lg text-xs font-semibold transition {{ $report['timeframe'] === $tfKey ? 'bg-brand text-white shadow-2xs' : 'bg-slate-100 text-ink hover:bg-slate-200' }}">
                            {{ $tfLabel }}
                        </a>
                    @endforeach
                </nav>
            </div>

            @include('analytics._dashboard', ['report' => $report])

            <!-- Top Communities by Gross Revenue -->
            <section class="bg-surface rounded-xl border border-line shadow-2xs overflow-hidden">
                <div class="px-5 py-4 border-b border-line/60">
                    <h2 class="text-base font-semibold text-ink">{{ __('Top Communities by Gross Revenue') }}</h2>
                    <p class="text-xs text-muted mt-0.5">{{ __('Communities ranked by completed order revenue during the selected period.') }}</p>
                </div>

                @if (empty($report['topCommunities']))
                    <div class="px-5 py-10 text-center text-sm text-muted">
                        {{ __('No completed orders recorded across communities in this period.') }}
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-line/60 text-sm">
                            <thead class="bg-slate-50/80 text-xs font-semibold text-muted">
                                <tr>
                                    <th scope="col" class="px-5 py-3 text-left">{{ __('Community') }}</th>
                                    <th scope="col" class="px-5 py-3 text-right whitespace-nowrap">{{ __('Completed orders') }}</th>
                                    <th scope="col" class="px-5 py-3 text-right whitespace-nowrap">{{ __('Gross revenue') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line/50 tabular-nums">
                                @foreach ($report['topCommunities'] as $item)
                                    <tr class="hover:bg-slate-50/60 transition-colors">
                                        <td class="px-5 py-3 font-medium text-ink">
                                            {{ $item['name'] }}
                                            <span class="block text-xs font-mono text-muted">{{ $item['slug'] }}</span>
                                        </td>
                                        <td class="px-5 py-3 text-right text-ink">{{ number_format($item['order_count']) }}</td>
                                        <td class="px-5 py-3 text-right font-semibold text-brand whitespace-nowrap">{{ $item['formatted_gross_revenue'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-app-layout>
