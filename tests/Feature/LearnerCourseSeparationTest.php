<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\Course;
use App\Models\CourseSection;
use App\Models\Lesson;
use App\Models\User;
use App\Services\SafeEmbedFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LearnerCourseSeparationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{Community, Course, CourseSection, Lesson, User}
     */
    private function createCourseHierarchy(): array
    {
        $creator = User::factory()->create();
        $community = Community::factory()->create([
            'creator_id' => $creator->id,
            'status' => 'ACTIVE',
        ]);
        $course = Course::factory()->published()->create([
            'community_id' => $community->id,
            'title' => 'Fullstack Architecture',
        ]);
        $section = CourseSection::factory()->create([
            'course_id' => $course->id,
            'title' => 'Module 1: Core Concepts',
        ]);
        $lesson = Lesson::factory()->published()->create([
            'course_section_id' => $section->id,
            'title' => 'Lesson 1: Safe Separation',
            'content' => 'Core lesson body content.',
            'video_url' => null,
        ]);

        return [$community, $course, $section, $lesson, $creator];
    }

    public function test_ac01_creator_opens_course_in_clean_student_view_with_manage_button(): void
    {
        [$community, $course, $section, $lesson, $creator] = $this->createCourseHierarchy();

        $courseResponse = $this->actingAs($creator)->get(route('communities.courses.show', [$community, $course]));
        $courseResponse->assertOk();
        $courseResponse->assertSee('Quản lý khóa học');
        $courseResponse->assertSee(route('communities.manage.courses.show', [$community, $course]), false);

        // Inline administrative clutter must not appear on the learner course overview
        $courseResponse->assertDontSee('name="_form" value="edit-course"', false);
        $courseResponse->assertDontSee('name="_form" value="create-section"', false);
        $courseResponse->assertDontSee('name="_form" value="edit-section-'.$section->id.'"', false);
        $courseResponse->assertDontSee('name="_form" value="create-lesson-'.$section->id.'"', false);

        // Learner lesson view also stays free from inline edit drawer, while linking to dedicated editor
        $lessonResponse = $this->actingAs($creator)->get(route('communities.lessons.show', [$community, $course, $lesson]));
        $lessonResponse->assertOk();
        $lessonResponse->assertSee(route('communities.manage.lessons.edit', [$community, $course, $lesson]), false);
        $lessonResponse->assertDontSee('name="_form" value="edit-lesson"', false);
        $lessonResponse->assertDontSee('Edit Lesson Details');
    }

    public function test_ac02_creator_can_open_and_save_from_dedicated_full_page_lesson_editor(): void
    {
        [$community, $course, $section, $lesson, $creator] = $this->createCourseHierarchy();

        // Management workspace links to the dedicated full-page editor
        $manageResponse = $this->actingAs($creator)->get(route('communities.manage.courses.show', [$community, $course, 'lesson' => $lesson->id]));
        $manageResponse->assertOk();
        $manageResponse->assertSee(route('communities.manage.lessons.edit', [$community, $course, $lesson]), false);

        // Dedicated full-page editor renders cleanly with preview endpoint and full-width workspace
        $editUrl = route('communities.manage.lessons.edit', [$community, $course, $lesson]);
        $editResponse = $this->actingAs($creator)->get($editUrl);
        $editResponse->assertOk();
        $editResponse->assertSee('Trình soạn thảo toàn trang');
        $editResponse->assertSee($lesson->title);
        $editResponse->assertSee('name="embed_code"', false);
        $editResponse->assertSee('lessonAuthoring(', false);
        $editResponse->assertSee('courses\/'.$course->id.'\/lessons\/preview', false);

        // Saving from the dedicated editor persists changes
        $updateResponse = $this->actingAs($creator)
            ->from($editUrl)
            ->put(route('communities.lessons.update', [$community, $course, $section, $lesson]), [
                '_form' => 'edit-lesson-full-'.$lesson->id,
                'title' => 'Updated Full-Page Title',
                'content' => "## Heading\n\nUpdated long-form lesson content.",
                'video_url' => '',
                'embed_code' => '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" title="Architecture Talk"></iframe>',
                'status' => 'PUBLISHED',
            ]);

        $updateResponse->assertRedirect($editUrl);
        $lesson->refresh();
        $this->assertSame('Updated Full-Page Title', $lesson->title);
        $this->assertNotNull($lesson->embed_code);
        $this->assertStringContainsString('https://www.youtube.com/embed/dQw4w9WgXcQ', $lesson->embed_code);
    }

    public function test_ac03_enrolled_learner_toggles_lesson_completion_via_ajax_and_updates_percentage(): void
    {
        [$community, $course, $section, $lesson] = $this->createCourseHierarchy();
        Lesson::factory()->published()->create([
            'course_section_id' => $section->id,
            'title' => 'Lesson 2: Follow-up',
        ]);

        $learner = User::factory()->create();
        CommunityMembership::factory()->active()->create([
            'community_id' => $community->id,
            'user_id' => $learner->id,
        ]);

        // Mark complete via AJAX JSON
        $completeResponse = $this->actingAs($learner)->postJson(
            route('communities.lessons.progress.update', [$community, $course, $lesson]),
            ['completed' => 1]
        );

        $completeResponse->assertOk()->assertJson([
            'lesson_id' => $lesson->id,
            'completed' => true,
            'course_completed_lessons_count' => 1,
            'course_published_lessons_count' => 2,
            'course_progress_percentage' => 50,
        ]);

        // Toggle back to incomplete
        $incompleteResponse = $this->actingAs($learner)->postJson(
            route('communities.lessons.progress.update', [$community, $course, $lesson]),
            ['completed' => 0]
        );

        $incompleteResponse->assertOk()->assertJson([
            'lesson_id' => $lesson->id,
            'completed' => false,
            'course_completed_lessons_count' => 0,
            'course_published_lessons_count' => 2,
            'course_progress_percentage' => 0,
        ]);
    }

    public function test_ac04_safe_embed_filter_strips_xss_and_rejects_non_whitelisted_origins(): void
    {
        [$community, $course, $section, $lesson, $creator] = $this->createCourseHierarchy();

        // 1. Malicious wrapper + event handlers around a whitelisted iframe are stripped cleanly
        $dirtyPayload = '<script>alert("xss")</script><iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ" onload="alert(1)" onerror="alert(2)" srcdoc="<script>evil()</script>" title="Clean &quot;Title&quot;"></iframe><img src=x onerror=alert(3)>';

        $this->actingAs($creator)
            ->put(route('communities.lessons.update', [$community, $course, $section, $lesson]), [
                'title' => $lesson->title,
                'content' => '',
                'video_url' => '',
                'embed_code' => $dirtyPayload,
                'status' => 'PUBLISHED',
            ])
            ->assertSessionHasNoErrors();

        $lesson->refresh();
        $this->assertNotNull($lesson->embed_code);
        $this->assertStringContainsString('https://www.youtube.com/embed/dQw4w9WgXcQ', $lesson->embed_code);
        $this->assertStringNotContainsString('<script', strtolower($lesson->embed_code));
        $this->assertStringNotContainsString('onload', strtolower($lesson->embed_code));
        $this->assertStringNotContainsString('onerror', strtolower($lesson->embed_code));
        $this->assertStringNotContainsString('srcdoc', strtolower($lesson->embed_code));
        $this->assertStringNotContainsString('<img', strtolower($lesson->embed_code));

        // 2. Non-whitelisted origins and raw script payloads are rejected with validation errors
        foreach ([
            '<iframe src="https://evil.example/embed/123"></iframe>',
            '<iframe src="javascript:alert(1)"></iframe>',
            '<iframe src="http://www.youtube.com/embed/dQw4w9WgXcQ"></iframe>',
            '<script>alert(1)</script>',
            '<iframe src="https://youtube.com.evil.test/embed/dQw4w9WgXcQ"></iframe>',
        ] as $malicious) {
            $this->assertNull(SafeEmbedFilter::sanitize($malicious));

            $this->actingAs($creator)
                ->put(route('communities.lessons.update', [$community, $course, $section, $lesson]), [
                    'title' => $lesson->title,
                    'content' => 'Body',
                    'video_url' => '',
                    'embed_code' => $malicious,
                    'status' => 'PUBLISHED',
                ])
                ->assertSessionHasErrors('embed_code');
        }
    }

    public function test_ac05_youtube_links_and_sanitized_iframe_embed_codes_render_in_16_9_container(): void
    {
        [$community, $course, $section, $lesson] = $this->createCourseHierarchy();
        $learner = User::factory()->create();
        CommunityMembership::factory()->active()->create([
            'community_id' => $community->id,
            'user_id' => $learner->id,
        ]);

        // Case 1: Shortened YouTube URL (youtu.be)
        $lesson->update([
            'video_url' => 'https://youtu.be/dQw4w9WgXcQ',
            'embed_code' => null,
        ]);

        $shortRes = $this->actingAs($learner)->get(route('communities.lessons.show', [$community, $course, $lesson]));
        $shortRes->assertOk();
        $shortRes->assertSee('aspect-video', false);
        $shortRes->assertSee('https://www.youtube.com/embed/dQw4w9WgXcQ', false);

        // Case 2: Sanitized iframe embed code (youtube-nocookie) without video_url
        $lesson->update([
            'video_url' => null,
            'embed_code' => SafeEmbedFilter::sanitize('<iframe src="https://www.youtube-nocookie.com/embed/M7lc1UVf-VE" onload="alert(1)"></iframe>'),
        ]);

        $embedRes = $this->actingAs($learner)->get(route('communities.lessons.show', [$community, $course, $lesson]));
        $embedRes->assertOk();
        $embedRes->assertSee('aspect-video', false);
        $embedRes->assertSee('https://www.youtube.com/embed/M7lc1UVf-VE', false);
        $embedRes->assertDontSee('onload="alert(1)"', false);
    }

    public function test_ac06_unauthorized_learner_cannot_access_manage_course_or_dedicated_editor(): void
    {
        [$community, $course, $section, $lesson] = $this->createCourseHierarchy();

        $learner = User::factory()->create();
        CommunityMembership::factory()->active()->create([
            'community_id' => $community->id,
            'user_id' => $learner->id,
        ]);
        $outsider = User::factory()->create();

        foreach ([$learner, $outsider] as $actor) {
            $this->actingAs($actor)
                ->get(route('communities.manage.courses.show', [$community, $course]))
                ->assertNotFound();

            $this->actingAs($actor)
                ->get(route('communities.manage.lessons.edit', [$community, $course, $lesson]))
                ->assertNotFound();
        }
    }
}
