<x-app-layout>
    @php
        $formKey = 'edit-lesson-full-'.$lesson->id;
    @endphp

    <div class="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6 lg:py-8">
        <x-classroom-feedback />

        {{-- Dedicated Full-Page Lesson Editor Header --}}
        <header class="rounded-xl border border-line bg-surface p-5 sm:p-6 shadow-2xs">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0 space-y-2">
                    <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs font-medium text-muted">
                        <a href="{{ route('communities.manage.courses.show', [$community, $course, 'lesson' => $lesson->id]) }}" class="hover:text-brand transition-colors">
                            {{ __('Quản lý khóa học') }}
                        </a>
                        <span aria-hidden="true">&rsaquo;</span>
                        <span class="min-w-0 break-words text-muted">{{ $course->title }}</span>
                        @if ($lesson->section)
                            <span aria-hidden="true">&rsaquo;</span>
                            <span class="min-w-0 break-words text-muted">{{ $lesson->section->title }}</span>
                        @endif
                        <span aria-hidden="true">&rsaquo;</span>
                        <span class="font-semibold text-ink">{{ __('Trình soạn thảo toàn trang') }}</span>
                    </nav>

                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="min-w-0 break-words text-xl sm:text-2xl font-bold tracking-tight text-ink">
                            {{ $lesson->title }}
                        </h1>
                        @if ($lesson->isPublished())
                            <span class="inline-flex items-center rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                {{ __('Đã xuất bản') }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2.5 py-0.5 text-xs font-semibold text-amber-800">
                                {{ __('Bản nháp') }}
                            </span>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a href="{{ route('communities.manage.courses.show', [$community, $course, 'lesson' => $lesson->id]) }}"
                       class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink shadow-2xs transition-colors hover:bg-slate-50">
                        <span aria-hidden="true">&larr;</span>
                        <span>{{ __('Quay lại quản lý khóa học') }}</span>
                    </a>
                    <a href="{{ route('communities.lessons.show', [$community, $course, $lesson]) }}"
                       class="inline-flex min-h-10 items-center justify-center gap-1.5 rounded-lg border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink shadow-2xs transition-colors hover:bg-slate-50">
                        <span>{{ __('Xem bài học') }}</span>
                    </a>
                </div>
            </div>
        </header>

        {{-- Full-Width Authoring Workspace --}}
        <section aria-label="{{ __('Khung soạn thảo toàn trang') }}" class="rounded-xl border border-line bg-surface p-5 sm:p-8 shadow-2xs">
            <form method="POST" action="{{ route('communities.lessons.update', [$community, $course, $lesson->section, $lesson]) }}" class="space-y-6">
                @csrf
                @method('PUT')
                <input type="hidden" name="_form" value="{{ $formKey }}">

                <x-classroom-lesson-fields :form-key="$formKey" :lesson="$lesson" :course="$course" :community="$community" />

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-5">
                    <p class="text-xs text-muted">
                        {{ __('Hủy xuất bản để ẩn nội dung; không hỗ trợ xóa vĩnh viễn.') }}
                    </p>
                    <div class="flex items-center gap-3">
                        <a href="{{ route('communities.manage.courses.show', [$community, $course, 'lesson' => $lesson->id]) }}"
                           class="inline-flex min-h-10 items-center justify-center rounded-lg border border-line bg-surface px-4 py-2 text-xs font-semibold text-ink transition-colors hover:bg-slate-50">
                            {{ __('Quay lại') }}
                        </a>
                        <x-primary-button>
                            {{ __('Lưu bài học') }}
                        </x-primary-button>
                    </div>
                </div>
            </form>
        </section>
    </div>
</x-app-layout>
