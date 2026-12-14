<?php

namespace Tests\Feature;

use App\Http\Requests\StoreWebinarSimulatedEngagementRequest;
use App\Models\Community;
use App\Models\Event;
use App\Models\User;
use App\Services\WebinarSimulatedEngagementService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class WebinarSimulatedEngagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewer_count_dynamics_stay_within_min_max_without_abrupt_leaps(): void
    {
        $service = app(WebinarSimulatedEngagementService::class);
        $config = [
            'min_viewers' => 40,
            'max_viewers' => 110,
            'max_step_per_tick' => 3,
            'seed' => 42,
        ];

        $previous = $service->computeViewerCount($config, 0);
        $this->assertGreaterThanOrEqual(40, $previous);
        $this->assertLessThanOrEqual(110, $previous);

        for ($tick = 1; $tick <= 80; $tick++) {
            $next = $service->computeViewerCount($config, $tick * 3, $previous);
            $this->assertGreaterThanOrEqual(40, $next);
            $this->assertLessThanOrEqual(110, $next);
            $this->assertLessThanOrEqual(3, abs($next - $previous));
            $previous = $next;
        }
    }

    public function test_late_attendees_only_receive_prior_chat_history_without_leaking_future_messages(): void
    {
        $service = app(WebinarSimulatedEngagementService::class);
        $rawTimeline = [
            ['timestamp_seconds' => 180, 'sender_name' => 'Future User', 'avatar_seed' => 'f1', 'message' => 'Future secret offer'],
            ['timestamp_seconds' => 25, 'sender_name' => 'Early User', 'avatar_seed' => 'e1', 'message' => 'Welcome!'],
            ['timestamp_seconds' => 90, 'sender_name' => 'On-Time User', 'avatar_seed' => 'o1', 'message' => 'Great slide'],
            ['timestamp_seconds' => -5, 'sender_name' => 'Invalid', 'message' => 'Negative timestamp ignored'],
        ];

        $visible = $service->visibleTimelineAt($rawTimeline, 90);
        $this->assertCount(2, $visible);
        $this->assertSame(['Welcome!', 'Great slide'], array_column($visible, 'message'));

        $payload = $service->buildComponentPayload(
            ['min_viewers' => 25, 'max_viewers' => 50],
            $rawTimeline,
            90,
            'Học viên A',
            false
        );

        $this->assertSame(90, $payload['entrySeconds']);
        $this->assertCount(2, $payload['initialMessages']);
        $this->assertCount(2, $payload['timeline']);
        $this->assertNotContains('Future secret offer', array_column($payload['timeline'], 'message'));
    }

    public function test_blade_component_escapes_xss_payloads_and_renders_vietnamese_labels(): void
    {
        App::setLocale('vi');

        $xssMessage = '</script><script>alert("xss")</script><img src=x onerror=alert(1)>';
        $html = Blade::render(
            '<x-webinar-simulated-chat :config="$config" :timeline="$timeline" :entry-seconds="30" attendee-name="Đức Tiến" :include-future-for-playback="false" />',
            [
                'config' => ['min_viewers' => 30, 'max_viewers' => 60],
                'timeline' => [
                    ['timestamp_seconds' => 10, 'sender_name' => '<b>Host</b>', 'avatar_seed' => 'host', 'message' => $xssMessage],
                    ['timestamp_seconds' => 120, 'sender_name' => 'Late', 'avatar_seed' => 'late', 'message' => 'Future message must not appear'],
                ],
            ]
        );

        // Vietnamese UI copy (AC + M14/M17 localization)
        $this->assertStringContainsString('Trò chuyện hội thảo trực tuyến', $html);
        $this->assertStringContainsString('đang xem', $html);
        $this->assertStringContainsString('Nhập tin nhắn...', $html);
        $this->assertStringContainsString('for="webinar-simulated-chat-message-input"', $html);

        // AC-04: Future message excluded from late-joiner snapshot payload
        $this->assertStringNotContainsString('Future message must not appear', $html);

        // AC-05: Strict HTML escaping — zero raw <script> or onerror HTML injection, zero x-html
        $this->assertStringNotContainsString('<script>alert(', $html);
        $this->assertStringNotContainsString('</script><script>', $html);
        $this->assertStringNotContainsString('x-html', $html);

        $service = app(WebinarSimulatedEngagementService::class);
        $this->assertSame(
            '&lt;/script&gt;&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;',
            $service->escapeForHtml($xssMessage)
        );
    }

    public function test_store_request_validates_viewer_bounds_and_timeline_schema(): void
    {
        $request = new StoreWebinarSimulatedEngagementRequest;
        $rules = $request->rules();

        $valid = Validator::make([
            'min_viewers' => 20,
            'max_viewers' => 80,
            'timeline' => [
                [
                    'timestamp_seconds' => 15,
                    'sender_name' => 'Minh Anh',
                    'avatar_seed' => 'minh-anh',
                    'message' => 'Rất hữu ích!',
                ],
            ],
        ], $rules);
        $this->assertFalse($valid->fails());

        $invalid = Validator::make([
            'min_viewers' => 100,
            'max_viewers' => 50,
            'timeline' => [
                [
                    'timestamp_seconds' => -10,
                    'sender_name' => '',
                    'message' => '',
                ],
            ],
        ], $rules);
        $this->assertTrue($invalid->fails());
        $this->assertArrayHasKey('max_viewers', $invalid->errors()->toArray());
        $this->assertArrayHasKey('timeline.0.timestamp_seconds', $invalid->errors()->toArray());
        $this->assertArrayHasKey('timeline.0.sender_name', $invalid->errors()->toArray());
        $this->assertArrayHasKey('timeline.0.message', $invalid->errors()->toArray());
    }

    public function test_automated_webinar_event_persists_simulated_engagement_and_mounts_chat_on_show_page(): void
    {
        App::setLocale('vi');
        Carbon::setTestNow(Carbon::create(2027, 1, 20, 20, 5, 0, 'UTC'));

        try {
            $creator = User::factory()->create();
            $community = Community::factory()->create(['creator_id' => $creator->id]);

            // Invalid JSON script is rejected cleanly
            $bad = $this->actingAs($creator)->post(route('communities.events.store', $community), [
                'title' => 'Bad JSON Webinar',
                'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
                'timezone' => 'UTC',
                'starts_at' => '2027-01-20T20:00',
                'ends_at' => '2027-01-20T21:00',
                'webinar_video_url' => 'https://r2.example.com/webinars/demo/master.m3u8',
                'min_viewers' => 30,
                'max_viewers' => 90,
                'simulated_chat_script_json' => '{not-a-json-array}',
            ]);
            $bad->assertSessionHasErrors('simulated_chat_script_json');

            // Valid configuration persists and renders synchronized chat beside player
            $scriptJson = json_encode([
                ['timestamp_seconds' => 15, 'sender_name' => 'Minh Anh', 'avatar_seed' => 'minh', 'message' => 'Chào cả lớp!'],
                ['timestamp_seconds' => 60, 'sender_name' => 'XSS', 'avatar_seed' => 'x', 'message' => '<script>alert(1)</script>'],
                ['timestamp_seconds' => 900, 'sender_name' => 'Future', 'avatar_seed' => 'f', 'message' => 'Future message'],
            ], JSON_UNESCAPED_UNICODE);

            $store = $this->actingAs($creator)->post(route('communities.events.store', $community), [
                'title' => 'Hội thảo ghép EUR-95',
                'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
                'timezone' => 'UTC',
                'starts_at' => '2027-01-20T20:00',
                'ends_at' => '2027-01-20T21:00',
                'webinar_video_url' => 'https://r2.example.com/webinars/demo/master.m3u8',
                'min_viewers' => 30,
                'max_viewers' => 90,
                'simulated_chat_script_json' => $scriptJson,
            ]);
            $store->assertRedirect(route('communities.events.index', $community));

            $event = Event::query()->where('title', 'Hội thảo ghép EUR-95')->firstOrFail();
            $this->assertSame(30, $event->simulated_viewer_config['min_viewers'] ?? null);
            $this->assertSame(90, $event->simulated_viewer_config['max_viewers'] ?? null);
            $this->assertCount(3, $event->simulated_chat_script ?? []);

            $show = $this->actingAs($creator)->get(route('communities.events.show', [$community, $event]));
            $show->assertOk();
            $show->assertSee('Trò chuyện hội thảo trực tuyến');
            $show->assertSee('đang xem');
            $show->assertSee('webinar-simulated-chat');
            $show->assertDontSee('<script>alert(1)</script>', false);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_eur99_event_forms_render_visual_chat_builder_video_guidance_and_grouped_creator_navigation(): void
    {
        App::setLocale('vi');

        $creator = User::factory()->create();
        $community = Community::factory()->create(['creator_id' => $creator->id]);

        $create = $this->actingAs($creator)->get(route('communities.events.create', $community));
        $create->assertOk();
        $create->assertSee('webinarChatScriptBuilder');
        $create->assertSee('Tin nhắn kịch bản tự động');
        $create->assertSee('Chèn kịch bản mẫu');
        $create->assertSee('Thêm tin nhắn');
        $create->assertSee('Chỉnh sửa JSON nâng cao');
        $create->assertSee('.m3u8');

        $event = Event::factory()->create([
            'community_id' => $community->id,
            'creator_id' => $creator->id,
            'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
            'webinar_video_url' => 'https://cdn.example.com/demo/master.m3u8',
            'simulated_chat_script' => [
                ['timestamp_seconds' => 15, 'sender_name' => 'Minh Anh', 'avatar_seed' => 'minh-anh', 'message' => 'Xin chào lớp!'],
            ],
        ]);

        $edit = $this->actingAs($creator)->get(route('communities.events.edit', [$community, $event]));
        $edit->assertOk();
        $edit->assertSee('webinarChatScriptBuilder');
        $edit->assertSee('Minh Anh');
        $edit->assertSee('Chỉnh sửa JSON nâng cao');

        $manage = $this->actingAs($creator)->get(route('communities.manage', $community));
        $manage->assertOk();
        $manage->assertSee('Vận hành &amp; Học viên', false);
        $manage->assertSee('Kinh doanh &amp; Kiểm duyệt', false);
        $manage->assertSee('Cấu hình');
        $manage->assertSee(route('communities.manage', $community));
        $manage->assertSee(route('communities.orders.index', $community));
        $manage->assertSee(route('communities.edit', $community));
    }

    public function test_eur99_friendly_vietnamese_error_pages_preserve_http_status_and_hide_raw_error_codes(): void
    {
        App::setLocale('vi');

        $notFound = $this->get('/duong-dan-khong-ton-tai-eur99');
        $notFound->assertNotFound();
        $notFound->assertSee('Không tìm thấy nội dung này');
        $notFound->assertSee('Về trang chính');
        $notFound->assertDontSee('NOT FOUND');

        $stranger = User::factory()->create();

        $forbidden = $this->actingAs($stranger)->get(route('admin.communities.index'));
        $forbidden->assertForbidden();
        $forbidden->assertSee('Bạn chưa có quyền truy cập mục này');
        $forbidden->assertSee('Về trang chính');
        $forbidden->assertDontSee('FORBIDDEN');

        $this->assertStringContainsString('Phiên làm việc đã hết hạn', view('errors.419')->render());
        $this->assertStringContainsString('Bạn thao tác hơi nhanh rồi', view('errors.429')->render());
        $this->assertStringContainsString('Hệ thống đang gặp gián đoạn tạm thời', view('errors.500')->render());
        $this->assertStringContainsString('Hệ thống đang bảo trì', view('errors.503')->render());
    }
}
