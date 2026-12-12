<?php

namespace Tests\Feature;

use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\Event;
use App\Models\User;
use App\Services\AutomatedWebinarSyncService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

class AutomatedWebinarSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_creator_can_schedule_automated_webinar_and_invalid_video_urls_are_rejected(): void
    {
        $creator = User::factory()->create();
        $community = Community::factory()->create(['creator_id' => $creator->id]);

        $response = $this->actingAs($creator)->post(route('communities.events.store', $community), [
            'title' => 'Hội thảo tự động M17',
            'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
            'timezone' => 'UTC',
            'starts_at' => '2027-01-20T20:00',
            'ends_at' => '2027-01-20T21:00',
            'webinar_video_url' => 'https://cdn.example.com/webinars/launch.mp4',
            'description' => 'Phát sóng đồng bộ đúng 20:00 UTC.',
        ]);

        $response->assertRedirect(route('communities.events.index', $community));
        $this->assertDatabaseHas('events', [
            'community_id' => $community->id,
            'title' => 'Hội thảo tự động M17',
            'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
            'webinar_video_url' => 'https://cdn.example.com/webinars/launch.mp4',
        ]);

        // Reject missing or non-HTTPS video URL when event_type is AUTOMATED_WEBINAR
        $invalid = $this->actingAs($creator)->post(route('communities.events.store', $community), [
            'title' => 'Bad Webinar',
            'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
            'timezone' => 'UTC',
            'starts_at' => '2027-01-20T20:00',
            'ends_at' => '2027-01-20T21:00',
            'webinar_video_url' => 'http://insecure.example.com/video.mp4',
        ]);
        $invalid->assertSessionHasErrors('webinar_video_url');
    }

    public function test_pre_event_live_late_join_and_ended_sync_states_use_authoritative_server_utc(): void
    {
        $service = app(AutomatedWebinarSyncService::class);
        $creator = User::factory()->create();
        $community = Community::factory()->create(['creator_id' => $creator->id]);

        $startsAt = Carbon::create(2027, 1, 20, 20, 0, 0, 'UTC');
        $endsAt = Carbon::create(2027, 1, 20, 21, 0, 0, 'UTC');

        $event = Event::factory()->create([
            'community_id' => $community->id,
            'creator_id' => $creator->id,
            'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
            'webinar_video_url' => 'https://cdn.example.com/webinars/session.mp4',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => 'UTC',
            'status' => 'SCHEDULED',
        ]);

        // AC-01: 5 minutes prior -> PRE_EVENT with 300s countdown
        $preState = $service->buildSyncState($event, $startsAt->copy()->subMinutes(5));
        $this->assertSame(AutomatedWebinarSyncService::PHASE_PRE_EVENT, $preState['phase']);
        $this->assertSame(300, $preState['remaining_until_start_seconds']);
        $this->assertSame('00:05:00', $preState['formatted_countdown']);
        $this->assertSame(0, $preState['elapsed_seconds']);

        // QA regression: >24h countdown does not wrap around at 24 hours
        $this->assertSame('1 ngày 01:00:00', AutomatedWebinarSyncService::formatCountdown(90000, 'ngày'));

        // AC-02: 15 minutes late -> LIVE with exact 900s elapsed offset
        $liveState = $service->buildSyncState($event, $startsAt->copy()->addMinutes(15));
        $this->assertSame(AutomatedWebinarSyncService::PHASE_LIVE, $liveState['phase']);
        $this->assertSame(900, $liveState['elapsed_seconds']);
        $this->assertSame(2700, $liveState['remaining_live_seconds']);

        // AC-05: 5 minutes after end -> ENDED
        $endedState = $service->buildSyncState($event, $endsAt->copy()->addMinutes(5));
        $this->assertSame(AutomatedWebinarSyncService::PHASE_ENDED, $endedState['phase']);
        $this->assertSame(3600, $endedState['elapsed_seconds']);
        $this->assertSame(0, $endedState['remaining_live_seconds']);
    }

    public function test_webinar_show_renders_vietnamese_controls_without_native_scrubbing_and_sync_endpoint_enforces_access(): void
    {
        App::setLocale('vi');
        Carbon::setTestNow(Carbon::create(2027, 1, 20, 20, 15, 0, 'UTC'));

        try {
            $creator = User::factory()->create();
            $member = User::factory()->create();
            $outsider = User::factory()->create();
            $community = Community::factory()->create(['creator_id' => $creator->id]);

            CommunityMembership::factory()->create([
                'community_id' => $community->id,
                'user_id' => $member->id,
                'status' => 'ACTIVE',
            ]);

            $event = Event::factory()->create([
                'community_id' => $community->id,
                'creator_id' => $creator->id,
                'title' => 'Phát sóng tự động',
                'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
                'webinar_video_url' => 'https://cdn.example.com/webinars/live.mp4',
                'starts_at' => Carbon::create(2027, 1, 20, 20, 0, 0, 'UTC'),
                'ends_at' => Carbon::create(2027, 1, 20, 21, 0, 0, 'UTC'),
                'timezone' => 'UTC',
                'status' => 'SCHEDULED',
            ]);

            $showResponse = $this->actingAs($member)->get(route('communities.events.show', [$community, $event]));
            $showResponse->assertOk();

            // AC-06: Vietnamese labels rendered
            $showResponse->assertSee('Hội thảo tự động');
            $showResponse->assertSee('Phòng chờ phát sóng');
            $showResponse->assertSee('Vào phòng phát sóng');
            $showResponse->assertSee('Đang phát trực tiếp');
            $showResponse->assertSee('Bật âm thanh');
            $showResponse->assertSee('Hội thảo đã kết thúc');

            // AC-03: Native <video controls> scrubbing attribute must NOT be present
            $html = $showResponse->getContent();
            $this->assertIsString($html);
            $this->assertDoesNotMatchRegularExpression('/<video\b[^>]*\bcontrols(?:\s|=|>)/i', $html);

            // Sync endpoint returns exact elapsed_seconds = 900 for authorized member
            $syncResponse = $this->actingAs($member)->getJson(route('communities.events.sync', [$community, $event]));
            $syncResponse->assertOk();
            $syncResponse->assertJson([
                'phase' => AutomatedWebinarSyncService::PHASE_LIVE,
                'elapsed_seconds' => 900,
                'duration_seconds' => 3600,
            ]);

            // Outsider is denied access (404 per EventPolicy)
            $this->actingAs($outsider)
                ->getJson(route('communities.events.sync', [$community, $event]))
                ->assertNotFound();
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_eur98_hls_m3u8_url_is_accepted_and_renders_preload_metadata_and_vietnamese_buffering_recovery_labels(): void
    {
        App::setLocale('vi');
        Carbon::setTestNow(Carbon::create(2027, 1, 20, 20, 10, 0, 'UTC'));

        try {
            $creator = User::factory()->create();
            $community = Community::factory()->create(['creator_id' => $creator->id]);

            $store = $this->actingAs($creator)->post(route('communities.events.store', $community), [
                'title' => 'Hội thảo HLS 2GB',
                'event_type' => Event::TYPE_AUTOMATED_WEBINAR,
                'timezone' => 'UTC',
                'starts_at' => '2027-01-20T20:00',
                'ends_at' => '2027-01-20T21:00',
                'webinar_video_url' => 'https://r2.example.com/webinars/launch/master.m3u8',
            ]);
            $store->assertRedirect(route('communities.events.index', $community));

            $event = Event::query()->where('title', 'Hội thảo HLS 2GB')->firstOrFail();
            $response = $this->actingAs($creator)->get(route('communities.events.show', [$community, $event]));
            $response->assertOk();

            $html = $response->getContent();
            $this->assertIsString($html);
            $this->assertStringContainsString('preload="metadata"', $html);
            // Non-Safari browsers must attach .m3u8 via hls.js, not raw <video src="...m3u8">
            $this->assertDoesNotMatchRegularExpression('/<video\b[^>]*\bsrc="[^"]*\.m3u8"/i', $html);

            // Vietnamese buffering & error recovery labels (EUR-98 AC-05)
            $response->assertSee('Đang kết nối luồng phát sóng...');
            $response->assertSee('Không thể tải video phát sóng. Vui lòng kiểm tra kết nối và thử lại.');
            $response->assertSee('Thử kết nối lại');
        } finally {
            Carbon::setTestNow();
        }
    }
}
