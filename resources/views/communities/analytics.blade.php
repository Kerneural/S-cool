<x-app-layout>
    <div class="py-8 sm:py-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-community-workspace :community="$community" active-tab="analytics" />

            <!-- Header & Timeframe Selector -->
            <div class="bg-surface p-5 sm:p-6 rounded-xl border border-line shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="min-w-0">
                    <h1 class="text-xl sm:text-2xl font-bold text-ink tracking-tight">
                        {{ __('Visual Analytics & Revenue') }}
                    </h1>
                    <p class="text-xs sm:text-sm text-muted mt-1">
                        {{ __('Traffic sources, member growth, completed orders, and gross revenue for') }}
                        <span class="font-semibold text-ink">{{ $community->name }}</span>.
                    </p>
                    <div class="text-xs text-muted mt-1.5 flex flex-wrap items-center gap-2">
                        <span>{{ __('Date window:') }}</span>
                        <span class="font-mono bg-slate-100 px-2 py-0.5 rounded text-ink text-[11px]">{{ $report['startUtc']->format('Y-m-d') }}</span>
                        <span>{{ __('to') }}</span>
                        <span class="font-mono bg-slate-100 px-2 py-0.5 rounded text-ink text-[11px]">{{ $report['endUtcExclusive']->copy()->subDay()->format('Y-m-d') }}</span>
                        <span>({{ __('Timezone: UTC') }})</span>
                    </div>
                </div>

                <!-- Timeframe Selector Pills -->
                <nav class="flex flex-wrap items-center gap-1.5 shrink-0" aria-label="{{ __('Timeframe selector') }}">
                    @foreach (['7d' => __('7 days'), '30d' => __('30 days'), '90d' => __('3 months')] as $tfKey => $tfLabel)
                        <a href="{{ route('communities.manage.analytics', ['community' => $community, 'timeframe' => $tfKey]) }}"
                           @if ($report['timeframe'] === $tfKey) aria-current="page" @endif
                           class="inline-flex min-h-10 items-center px-3.5 py-2 rounded-lg text-xs font-semibold transition {{ $report['timeframe'] === $tfKey ? 'bg-brand text-white shadow-2xs' : 'bg-slate-100 text-ink hover:bg-slate-200' }}">
                            {{ $tfLabel }}
                        </a>
                    @endforeach
                </nav>
            </div>

            @include('analytics._dashboard', ['report' => $report])
        </div>
    </div>
</x-app-layout>
