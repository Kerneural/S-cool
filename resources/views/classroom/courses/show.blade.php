<x-app-layout>
    @php
        $viewer = auth()->user();
        $tracksProgress = $isActiveMember && $course->isPublished() && $isEntitled;
        $orderedLessons = $course->sections->flatMap->lessons;
        $entryLessons = $isCreator ? $orderedLessons : $orderedLessons->filter(fn ($item) => $item->isPublished());
        $firstLesson = $entryLessons->first();
        $nextIncomplete = $tracksProgress ? $entryLessons->first(fn ($item) => $item->isPublished() && ! $item->isCompletedBy($viewer)) : null;
        $entryLesson = null;
        $entryLabel = null;
        if ($isEntitled && $firstLesson) {
            if (! $tracksProgress) {
                [$entryLesson, $entryLabel] = [$firstLesson, $isCreator ? __('Preview first lesson') : __('Start course')];
            } elseif ($progressSummary['completed'] === 0) {
                [$entryLesson, $entryLabel] = [$firstLesson, __('Start course')];
            } elseif ($nextIncomplete) {
                [$entryLesson, $entryLabel] = [$nextIncomplete, __('Continue course')];
            } else {
                [$entryLesson, $entryLabel] = [$firstLesson, __('Review course')];
            }
        }
        $openSectionId = ($nextIncomplete ?? $firstLesson)?->course_section_id ?? $course->sections->first()?->id;
        $lessonCount = $isCreator ? $orderedLessons->count() : $entryLessons->count();
    @endphp

    <div class="mx-auto max-w-5xl space-y-8 px-4 py-6 sm:px-6 lg:py-8">
        <x-classroom-feedback />

        <!-- Course identity and the one learning action come before the curriculum -->
        <section class="rounded-xl border border-line bg-surface p-5 sm:p-6">
            <nav aria-label="{{ __('Breadcrumb') }}" class="mb-4 text-sm text-muted">
                <a class="underline-offset-4 transition-colors duration-150 hover:text-brand hover:underline" href="{{ route('communities.classroom.index', $community) }}">
                    <span aria-hidden="true">&larr;</span> {{ __('Classroom') }}
                </a>
            </nav>
            <div class="flex flex-col gap-6 md:flex-row md:items-start">
                <div class="min-w-0 flex-1 space-y-4">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($course->isOneTime())
                            <span class="rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-800">
                                {{ __('One-time Purchase') }} — {{ $course->formattedPrice() }}
                            </span>
                        @else
                            <span class="rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-xs font-semibold text-emerald-700">
                                {{ __('Included with Community') }}
                            </span>
                        @endif
                        @if ($isCreator)
                            <span class="rounded-md bg-slate-100 px-2 py-0.5 text-xs font-semibold text-ink">{{ __($course->status) }}</span>
                        @endif
                        @if ($isEntitled)
                            <span class="text-xs text-muted">
                                {{ trans_choice(':count section|:count sections', $course->sections->count(), ['count' => $course->sections->count()]) }}
                                · {{ trans_choice(':count lesson|:count lessons', $lessonCount, ['count' => $lessonCount]) }}
                            </span>
                        @endif
                    </div>

                    <h1 class="break-words text-2xl font-bold leading-tight tracking-tight text-ink sm:text-3xl">{{ $course->title }}</h1>

                    @if ($isEntitled && filled($course->description))
                        <p class="max-w-prose whitespace-pre-line break-words text-base leading-relaxed text-muted">{{ $course->description }}</p>
                    @endif

                    @if ($tracksProgress)
                        <div aria-label="{{ __('Your Progress') }}" role="group" class="max-w-md space-y-1.5">
                            <div class="flex items-baseline justify-between gap-3 text-sm">
                                <span class="font-semibold text-ink">{{ __('Your Progress') }}</span>
                                <span class="tabular-nums text-muted">{{ $progressSummary['completed'] }} {{ __('of') }} {{ $progressSummary['total'] }} {{ __('completed') }} ({{ $progressSummary['percentage'] }}%)</span>
                            </div>
                            <progress class="lesson-rail__progress" max="100" value="{{ $progressSummary['percentage'] }}" aria-label="{{ __('Course completion percentage') }}">{{ $progressSummary['percentage'] }}%</progress>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        @if ($entryLesson)
                            <a href="{{ route('communities.lessons.show', [$community, $course, $entryLesson]) }}"
                               class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand px-5 text-sm font-semibold text-white shadow-xs transition-colors duration-150 hover:bg-brand-hover">
                                <span>{{ $entryLabel }}</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                            @if ($entryLesson->isNot($firstLesson))
                                <span class="min-w-0 break-words text-sm text-muted">{{ __('Next:') }} <span class="font-medium text-ink">{{ $entryLesson->title }}</span></span>
                            @endif
                        @elseif ($isEntitled)
                            <p class="text-sm text-muted">{{ __('No lessons are available in this course yet.') }}</p>
                        @endif
                        @if (($isEntitled || $isCreator) && $course->isPublished())
                            <a href="{{ route('communities.posts.index', [$community, 'course_id' => $course->id]) }}"
                               class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-line px-4 text-sm font-semibold text-ink transition-colors duration-150 hover:border-slate-300 hover:bg-slate-50">
                                <svg class="h-4 w-4 text-brand" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                                <span>{{ __('Discuss this course') }}</span>
                            </a>
                        @endif
                        @if ($isCreator)
                            <a href="{{ route('communities.manage.courses.show', [$community, $course]) }}"
                               class="inline-flex min-h-11 items-center gap-2 rounded-lg bg-brand px-4 text-sm font-semibold text-white shadow-xs transition-colors duration-150 hover:bg-brand-hover">
                                <span>{{ __('Quản lý khóa học') }}</span>
                                <span aria-hidden="true">&rarr;</span>
                            </a>
                        @endif
                    </div>
                </div>

                @if ($course->cover_path)
                    <x-media-frame :src="route('communities.courses.cover', [$community, $course])" width="640" height="360" class="w-full shrink-0 rounded-lg border border-line md:w-72" />
                @endif
            </div>
        </section>

        @if ($isActiveMember && $course->isPublished() && ! $isEntitled)
            <section aria-label="{{ __('Course Purchase') }}" class="rounded-xl border border-amber-200 bg-amber-50/60 p-6 sm:p-8">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-6">
                    <div class="space-y-2">
                        <div class="inline-flex items-center gap-1.5 rounded-md bg-amber-500/15 px-2.5 py-0.5 text-xs font-semibold text-amber-900 border border-amber-500/30">
                            <span aria-hidden="true">🔒</span> {{ __('Paid Course') }}
                        </div>
                        <h2 class="text-xl sm:text-2xl font-bold text-ink tracking-tight">{{ __('Unlock full access to this course') }}</h2>
                        <p class="text-sm text-muted max-w-xl leading-relaxed">
                            {{ __('This course is available as a one-time purchase. Complete payment via SePay Test Mode to unlock all lessons.') }}
                        </p>
                        <p class="text-sm font-semibold text-ink pt-1">
                            {{ __('Price') }}: <span class="text-brand text-lg font-bold">{{ $course->formattedPrice() }}</span>
                        </p>
                    </div>
                    <div class="shrink-0">
                        <form method="POST" action="{{ route('communities.courses.checkout', [$community, $course]) }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-brand px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-brand-hover focus:outline-none focus:ring-2 focus:ring-brand focus:ring-offset-2 transition-colors cursor-pointer">
                                {{ __('Buy Course') }} — {{ $course->formattedPrice() }}
                            </button>
                        </form>
                    </div>
                </div>
            </section>
        @endif

        @if ($isEntitled)
            <section aria-labelledby="curriculum-heading" class="space-y-3">
                <h2 id="curriculum-heading" class="text-lg font-semibold text-ink">{{ __('Course content') }}</h2>
                @forelse ($course->sections as $section)
                    @php
                        $sectionPublished = $section->lessons->filter(fn ($item) => $item->isPublished());
                        $sectionDone = $tracksProgress ? $sectionPublished->filter(fn ($item) => $item->isCompletedBy($viewer))->count() : 0;
                    @endphp
                    <details class="curriculum-section min-w-0" @if ($section->id === $openSectionId) open @endif>
                        <summary>
                            <svg class="lesson-chevron outline-section__chevron h-4 w-4 shrink-0 text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                            <h3 class="min-w-0 flex-1 break-words text-base font-semibold text-ink">{{ $section->title }}</h3>
                            <span class="shrink-0 text-sm tabular-nums text-muted">
                                @if ($tracksProgress)
                                    {{ $sectionDone }}/{{ $sectionPublished->count() }} <span class="sr-only">{{ __('completed') }}</span>
                                @else
                                    {{ trans_choice(':count lesson|:count lessons', $section->lessons->count(), ['count' => $section->lessons->count()]) }}
                                @endif
                            </span>
                        </summary>

                        <ul>
                            @forelse ($section->lessons as $lesson)
                                @php
                                    $tracksItem = $tracksProgress && $lesson->isPublished();
                                    $isDone = $tracksItem && $lesson->isCompletedBy($viewer);
                                @endphp
                                <li class="flex flex-col sm:flex-row sm:items-center">
                                    <a href="{{ route('communities.lessons.show', [$community, $course, $lesson]) }}" class="outline-row min-w-0 flex-1 {{ $entryLesson?->is($lesson) && $tracksProgress ? 'outline-row--current' : '' }}">
                                        @if ($tracksItem)
                                            <span @class(['outline-row__state', 'outline-row__state--done' => $isDone]) aria-hidden="true">
                                                <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                            </span>
                                            <span class="sr-only">{{ $isDone ? __('Completed:') : __('Not completed:') }}</span>
                                        @else
                                            <span class="outline-row__state outline-row__state--none" aria-hidden="true"></span>
                                        @endif
                                        <span class="min-w-0 flex-1 break-words">{{ $lesson->title }}</span>
                                        @if ($lesson->hasVideo())
                                            <span class="inline-flex shrink-0 items-center gap-1 text-xs text-muted">
                                                <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true"><path d="M6.3 2.84A1.5 1.5 0 004 4.11v11.78a1.5 1.5 0 002.3 1.27l9.34-5.89a1.5 1.5 0 000-2.54L6.3 2.84z"/></svg>
                                                {{ __('Video') }}
                                            </span>
                                        @endif
                                        @if ($lesson->isPractical())
                                            <span class="shrink-0 rounded bg-teal-100 px-1.5 py-0.5 text-[11px] font-semibold text-teal-800">{{ __('Practical') }}</span>
                                        @endif
                                    </a>

                                    @if ($isCreator)
                                        <div class="flex shrink-0 items-center gap-2 px-5 pb-3 sm:pb-0 sm:pl-0">
                                            <span class="text-[11px] font-semibold px-2 py-0.5 rounded-md {{ $lesson->isPublished() ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' }}">
                                                {{ __($lesson->status) }}
                                            </span>
                                        </div>
                                    @endif
                                </li>
                            @empty
                                <li class="px-5 py-4 text-sm text-muted">{{ __('No lessons in this section.') }}</li>
                            @endforelse
                        </ul>
                    </details>
                @empty
                    <div class="rounded-xl bg-surface p-12 text-center text-muted border border-line">
                        <p class="text-sm">{{ __('No modules or sections yet.') }}</p>
                    </div>
                @endforelse
            </section>
        @endif
    </div>
</x-app-layout>
