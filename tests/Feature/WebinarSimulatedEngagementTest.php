<?php

namespace Tests\Feature;

use App\Http\Requests\StoreWebinarSimulatedEngagementRequest;
use App\Services\WebinarSimulatedEngagementService;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

class WebinarSimulatedEngagementTest extends TestCase
{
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
}
