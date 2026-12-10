<?php

namespace App\Http\Controllers;

use App\Models\Community;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Services\ClassroomMutation;
use App\Services\SafeEmbedFilter;
use App\Services\VideoEmbedService;
use App\Support\LessonMarkdown;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LessonController extends Controller
{
    public function show(Request $request, Community $community, Course $course, Lesson $lesson): View
    {
        // Strict ancestry and community check
        if (! $community->isActive()
            || $course->community_id !== $community->id
            || $lesson->section?->course_id !== $course->id) {
            abort(404);
        }

        Gate::authorize('view', $lesson);

        $user = $request->user();
        $isCreator = $community->isCreator($user);
        $isActiveMember = $community->memberships()->where('user_id', $user->id)->effective()->exists();

        // Non-creators cannot view if either course or lesson is DRAFT
        if (! $isCreator && (! $course->isPublished() || ! $lesson->isPublished())) {
            abort(404);
        }

        // Load progress for current lesson
        $lesson->load(['progresses' => function ($q) use ($user) {
            $q->where('user_id', $user->id);
        }]);

        // Load all course sections and lessons for navigation sidebar
        $course->load([
            'sections' => function ($query) use ($isCreator) {
                $query->ordered();
                if (! $isCreator) {
                    $query->whereHas('lessons', fn ($q) => $q->published());
                }
            },
            'sections.lessons' => function ($query) use ($isCreator, $user) {
                $query->ordered();
                if (! $isCreator) {
                    $query->published();
                }
                $query->with(['progresses' => function ($q) use ($user) {
                    $q->where('user_id', $user->id);
                }]);
            },
        ]);

        // Find previous and next lesson for navigation
        $allLessons = $course->sections->flatMap->lessons;
        $currentIndex = $allLessons->search(fn ($l) => $l->id === $lesson->id);
        $prevLesson = $currentIndex > 0 ? $allLessons->get($currentIndex - 1) : null;
        $nextLesson = $currentIndex !== false && $currentIndex < $allLessons->count() - 1 ? $allLessons->get($currentIndex + 1) : null;

        $currentProofOfWork = $lesson->isPractical() && $user ? $lesson->currentProofOfWorkFor($user) : null;
        $proofOfWorkHistory = $lesson->isPractical() && $user
            ? $lesson->proofOfWorks()->where('user_id', $user->id)->orderBy('revision', 'desc')->get()
            : collect();

        return view('classroom.lessons.show', compact('community', 'course', 'lesson', 'isCreator', 'isActiveMember', 'prevLesson', 'nextLesson', 'currentProofOfWork', 'proofOfWorkHistory'));
    }

    public function edit(Request $request, Community $community, Course $course, Lesson $lesson): View
    {
        if (! $community->isActive()
            || $course->community_id !== $community->id
            || $lesson->section?->course_id !== $course->id) {
            abort(404);
        }

        Gate::authorize('update', $course);

        $lesson->load('section');

        return view('classroom.lessons.edit', compact('community', 'course', 'lesson'));
    }

    public function store(Request $request, Community $community, Course $course, CourseSection $section): RedirectResponse
    {
        if ($course->community_id !== $community->id || $section->course_id !== $course->id) {
            abort(404);
        }

        Gate::authorize('update', $course);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required_without_all:video_url,embed_code', 'nullable', 'string', 'max:50000'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'embed_code' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:DRAFT,PUBLISHED'],
            'is_practical' => ['nullable', 'boolean'],
            'skill_label' => ['nullable', 'string', 'max:80'],
        ]);

        if (($validated['video_url'] ?? null) !== null && ! VideoEmbedService::isValid($validated['video_url'])) {
            throw ValidationException::withMessages([
                'video_url' => __('The video URL must be a valid HTTPS link from YouTube, Vimeo or Loom.'),
            ]);
        }

        $rawEmbedCode = isset($validated['embed_code']) ? trim((string) $validated['embed_code']) : '';
        if ($rawEmbedCode !== '') {
            $sanitizedEmbed = SafeEmbedFilter::sanitize($rawEmbedCode);
            if ($sanitizedEmbed === null) {
                throw ValidationException::withMessages([
                    'embed_code' => __('The embed code must contain a valid HTTPS iframe from YouTube, Vimeo or Loom.'),
                ]);
            }
            $validated['embed_code'] = $sanitizedEmbed;
        } else {
            $validated['embed_code'] = null;
        }

        $isPractical = $request->boolean('is_practical');
        $skillLabel = $isPractical ? trim((string) ($validated['skill_label'] ?? '')) : null;
        if ($isPractical && ($skillLabel === null || $skillLabel === '')) {
            throw ValidationException::withMessages([
                'skill_label' => __('A nonempty skill label (maximum 80 characters) is required for practical lessons.'),
            ]);
        }
        $validated['is_practical'] = $isPractical;
        $validated['skill_label'] = $skillLabel;

        ClassroomMutation::run($community, $course, $section, null, function ($community, $course, $section) use ($validated) {
            $section->lessons()->create($validated + ['order' => (int) $section->lessons()->max('order') + 1]);
        });

        return back()->with('status', __('Lesson created successfully.'));
    }

    public function update(Request $request, Community $community, Course $course, CourseSection $section, Lesson $lesson): RedirectResponse
    {
        if ($course->community_id !== $community->id
            || $section->course_id !== $course->id
            || $lesson->course_section_id !== $section->id) {
            abort(404);
        }

        Gate::authorize('update', $course);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required_without_all:video_url,embed_code', 'nullable', 'string', 'max:50000'],
            'video_url' => ['nullable', 'string', 'max:500'],
            'embed_code' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:DRAFT,PUBLISHED'],
            'is_practical' => ['nullable', 'boolean'],
            'skill_label' => ['nullable', 'string', 'max:80'],
        ]);

        if (($validated['video_url'] ?? null) !== null && ! VideoEmbedService::isValid($validated['video_url'])) {
            throw ValidationException::withMessages([
                'video_url' => __('The video URL must be a valid HTTPS link from YouTube, Vimeo or Loom.'),
            ]);
        }

        $rawEmbedCode = isset($validated['embed_code']) ? trim((string) $validated['embed_code']) : '';
        if ($rawEmbedCode !== '') {
            $sanitizedEmbed = SafeEmbedFilter::sanitize($rawEmbedCode);
            if ($sanitizedEmbed === null) {
                throw ValidationException::withMessages([
                    'embed_code' => __('The embed code must contain a valid HTTPS iframe from YouTube, Vimeo or Loom.'),
                ]);
            }
            $validated['embed_code'] = $sanitizedEmbed;
        } else {
            $validated['embed_code'] = null;
        }

        $isPractical = $request->boolean('is_practical');
        $skillLabel = $isPractical ? trim((string) ($validated['skill_label'] ?? '')) : null;
        if ($isPractical && ($skillLabel === null || $skillLabel === '')) {
            throw ValidationException::withMessages([
                'skill_label' => __('A nonempty skill label (maximum 80 characters) is required for practical lessons.'),
            ]);
        }
        $validated['is_practical'] = $isPractical;
        $validated['skill_label'] = $skillLabel;

        ClassroomMutation::run($community, $course, $section, $lesson, fn ($community, $course, $section, $lesson) => $lesson->update($validated));

        return back()->with('status', __('Lesson updated successfully.'));
    }

    public function destroy(Community $community, Course $course, CourseSection $section, Lesson $lesson): RedirectResponse
    {
        if ($course->community_id !== $community->id
            || $section->course_id !== $course->id
            || $lesson->course_section_id !== $section->id) {
            abort(404);
        }

        Gate::authorize('delete', $lesson);

        abort(404); // Use unpublish; content/progress must be retained.
    }

    public function reorder(Request $request, Community $community, Course $course, CourseSection $section): RedirectResponse
    {
        if ($course->community_id !== $community->id || $section->course_id !== $course->id) {
            abort(404);
        }

        Gate::authorize('update', $course);

        $validated = $request->validate([
            'order' => ['required', 'array', 'min:1'],
            'order.*' => ['required', 'integer'],
        ]);

        ClassroomMutation::run($community, $course, $section, null, fn ($community, $course, $section) => ClassroomMutation::reorder($section->lessons(), $validated['order']));

        return back()->with('status', __('Lessons reordered successfully.'));
    }

    public function preview(Request $request, Community $community, Course $course): JsonResponse
    {
        if ($course->community_id !== $community->id) {
            abort(404);
        }

        Gate::authorize('update', $course);

        $validated = $request->validate([
            'content' => ['nullable', 'string', 'max:50000'],
        ]);

        $html = LessonMarkdown::toHtml($validated['content'] ?? '', $course);

        return response()->json(['html' => $html]);
    }
}
