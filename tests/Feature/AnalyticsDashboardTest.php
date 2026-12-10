<?php

namespace Tests\Feature;

use App\Models\AnalyticsVisit;
use App\Models\Community;
use App\Models\CommunityMembership;
use App\Models\Course;
use App\Models\CourseEntitlement;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnalyticsDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_revenue_chart_displays_accurate_gross_sales_for_completed_orders_grouped_by_date(): void
    {
        $creator = User::factory()->create();
        $buyer = User::factory()->create();
        $admin = User::factory()->create(['is_platform_admin' => true]);

        $community = Community::factory()->create(['creator_id' => $creator->id]);
        $otherCommunity = Community::factory()->create(['creator_id' => User::factory()->create()->id]);

        $today = Carbon::now('UTC')->startOfDay()->addHours(10);
        $twoDaysAgo = Carbon::now('UTC')->subDays(2)->startOfDay()->addHours(10);

        // Succeeded orders in target community (150k + 250k on today, 100k two days ago = 500k)
        Payment::factory()->create([
            'community_id' => $community->id,
            'user_id' => $buyer->id,
            'amount' => 150000,
            'status' => Payment::STATUS_SUCCEEDED,
            'paid_at' => $today,
            'created_at' => $today,
        ]);
        Payment::factory()->create([
            'community_id' => $community->id,
            'user_id' => $buyer->id,
            'amount' => 250000,
            'status' => Payment::STATUS_SUCCEEDED,
            'paid_at' => $today,
            'created_at' => $today,
        ]);
        Payment::factory()->create([
            'community_id' => $community->id,
            'user_id' => $buyer->id,
            'amount' => 100000,
            'status' => Payment::STATUS_SUCCEEDED,
            'paid_at' => $twoDaysAgo,
            'created_at' => $twoDaysAgo,
        ]);

        // Non-completed orders must NOT be counted in gross revenue
        Payment::factory()->create([
            'community_id' => $community->id,
            'user_id' => $buyer->id,
            'amount' => 999000,
            'status' => Payment::STATUS_PENDING,
            'created_at' => $today,
        ]);
        Payment::factory()->create([
            'community_id' => $community->id,
            'user_id' => $buyer->id,
            'amount' => 888000,
            'status' => Payment::STATUS_FAILED,
            'created_at' => $today,
        ]);

        // Other community succeeded order (300k) must NOT leak into target community analytics
        Payment::factory()->create([
            'community_id' => $otherCommunity->id,
            'user_id' => $buyer->id,
            'amount' => 300000,
            'status' => Payment::STATUS_SUCCEEDED,
            'paid_at' => $today,
            'created_at' => $today,
        ]);

        $response = $this->actingAs($creator)->get(route('communities.manage.analytics', [
            'community' => $community,
            'timeframe' => '7d',
        ]));

        $response->assertOk();
        $response->assertSee('500.000 VND');
        $response->assertSee('400.000 VND');
        $response->assertSee('100.000 VND');
        $response->assertDontSee('999.000 VND');
        $response->assertDontSee('800.000 VND');

        $report = $response->viewData('report');
        $this->assertSame(500000, $report['kpis']['gross_revenue']);
        $this->assertSame(3, $report['kpis']['completed_orders']);

        $byDate = collect($report['series'])->keyBy('key');
        $this->assertSame(400000, $byDate[$today->format('Y-m-d')]['gross_revenue']);
        $this->assertSame(2, $byDate[$today->format('Y-m-d')]['order_count']);
        $this->assertSame(100000, $byDate[$twoDaysAgo->format('Y-m-d')]['gross_revenue']);
        $this->assertSame(1, $byDate[$twoDaysAgo->format('Y-m-d')]['order_count']);

        // Platform admin /admin/reports aggregates across all communities (500k + 300k = 800k)
        $adminResponse = $this->actingAs($admin)->get(route('admin.reports.index', ['timeframe' => '7d']));
        $adminResponse->assertOk();
        $adminResponse->assertSee('800.000 VND');
        $adminResponse->assertSee($community->name);
        $adminResponse->assertSee($otherCommunity->name);
        $this->assertSame(800000, $adminResponse->viewData('report')['kpis']['gross_revenue']);
        $this->assertSame(4, $adminResponse->viewData('report')['kpis']['completed_orders']);
    }

    public function test_traffic_analytics_log_and_display_sanitized_external_referrer_origins(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $community = Community::factory()->create(['creator_id' => $creator->id]);

        CommunityMembership::factory()->create([
            'community_id' => $community->id,
            'user_id' => $member->id,
            'status' => 'ACTIVE',
        ]);

        // External referrers with query strings/tokens (must be stripped to hostname only)
        $this->actingAs($member)
            ->withHeader('Referer', 'https://www.google.com/search?q=private-token-123')
            ->get(route('communities.posts.index', $community))
            ->assertOk();

        $this->actingAs($member)
            ->withHeader('Referer', 'https://facebook.com/groups/scool?fbclid=secret-xyz')
            ->get(route('communities.about', $community))
            ->assertOk();

        // Direct visit (no Referer header)
        $this->flushHeaders()
            ->actingAs($member)
            ->get(route('communities.posts.index', $community))
            ->assertOk();

        $this->assertDatabaseHas('analytics_visits', [
            'community_id' => $community->id,
            'referrer_type' => AnalyticsVisit::REFERRER_EXTERNAL,
            'referrer_host' => 'google.com',
        ]);
        $this->assertDatabaseHas('analytics_visits', [
            'community_id' => $community->id,
            'referrer_type' => AnalyticsVisit::REFERRER_EXTERNAL,
            'referrer_host' => 'facebook.com',
        ]);
        $this->assertDatabaseHas('analytics_visits', [
            'community_id' => $community->id,
            'referrer_type' => AnalyticsVisit::REFERRER_DIRECT,
            'referrer_host' => null,
        ]);

        // Ensure query tokens were never persisted
        $allHosts = DB::table('analytics_visits')->pluck('referrer_host')->filter()->implode(' ');
        $this->assertStringNotContainsString('private-token-123', $allHosts);
        $this->assertStringNotContainsString('secret-xyz', $allHosts);

        $response = $this->actingAs($creator)->get(route('communities.manage.analytics', [
            'community' => $community,
            'timeframe' => '7d',
        ]));

        $response->assertOk();
        $response->assertSee('google.com');
        $response->assertSee('facebook.com');

        $report = $response->viewData('report');
        $this->assertSame(3, $report['kpis']['total_visits']);
        $this->assertSame(2, $report['kpis']['external_visits']);
    }

    public function test_member_growth_distinguishes_free_community_members_and_paid_course_students(): void
    {
        $creator = User::factory()->create();
        $community = Community::factory()->create(['creator_id' => $creator->id]);
        $paidCourse = Course::factory()->create([
            'community_id' => $community->id,
            'access_mode' => 'ONE_TIME',
            'price' => 250000,
            'status' => 'PUBLISHED',
        ]);

        // 3 free community members (active membership, no course entitlement)
        $freeUsers = User::factory()->count(3)->create();
        foreach ($freeUsers as $user) {
            CommunityMembership::factory()->create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'status' => 'ACTIVE',
            ]);
        }

        // 2 paid course students (active membership + course entitlement)
        $paidUsers = User::factory()->count(2)->create();
        foreach ($paidUsers as $user) {
            CommunityMembership::factory()->create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'status' => 'ACTIVE',
            ]);

            CourseEntitlement::create([
                'community_id' => $community->id,
                'course_id' => $paidCourse->id,
                'user_id' => $user->id,
                'amount' => 250000,
                'currency' => 'VND',
            ]);
        }

        $response = $this->actingAs($creator)->get(route('communities.manage.analytics', [
            'community' => $community,
            'timeframe' => '30d',
        ]));

        $response->assertOk();
        $report = $response->viewData('report');

        $this->assertSame(3, $report['kpis']['new_free_members']);
        $this->assertSame(2, $report['kpis']['new_paid_students']);
        $this->assertSame(3, $report['kpis']['active_free_members_total']);
        $this->assertSame(2, $report['kpis']['paid_students_total']);
    }

    public function test_analytics_dashboard_loads_under_one_second_with_ten_thousand_synthetic_records(): void
    {
        $creator = User::factory()->create();
        $buyer = User::factory()->create();
        $admin = User::factory()->create(['is_platform_admin' => true]);
        $community = Community::factory()->create(['creator_id' => $creator->id]);

        $now = Carbon::now('UTC');
        $hosts = ['google.com', 'facebook.com', 'youtube.com', 'linkedin.com', null];

        // Bulk-insert 6,000 synthetic visits + 4,000 synthetic payments = 10,000 records
        $visitRows = [];
        for ($i = 0; $i < 6000; $i++) {
            $host = $hosts[$i % count($hosts)];
            $ts = $now->copy()->subDays($i % 30)->format('Y-m-d H:i:s');
            $visitRows[] = [
                'community_id' => $community->id,
                'user_id' => null,
                'path' => '/communities/'.$community->slug.'/posts',
                'referrer_type' => $host !== null ? AnalyticsVisit::REFERRER_EXTERNAL : AnalyticsVisit::REFERRER_DIRECT,
                'referrer_host' => $host,
                'visited_at' => $ts,
            ];

            if (count($visitRows) === 1000) {
                DB::table('analytics_visits')->insert($visitRows);
                $visitRows = [];
            }
        }

        $paymentRows = [];
        for ($i = 0; $i < 4000; $i++) {
            $ts = $now->copy()->subDays($i % 30)->format('Y-m-d H:i:s');
            $isSucceeded = ($i % 2) === 0;
            $paymentRows[] = [
                'external_reference' => 'SYN-'.Str::upper(Str::random(10)).'-'.$i,
                'community_id' => $community->id,
                'user_id' => $buyer->id,
                'community_invitation_id' => null,
                'purpose' => Payment::PURPOSE_COMMUNITY_ACCESS,
                'course_id' => null,
                'community_membership_id' => null,
                'membership_access_kind' => CommunityMembership::ACCESS_LIFETIME,
                'term_days' => null,
                'amount' => 100000,
                'currency' => 'VND',
                'status' => $isSucceeded ? Payment::STATUS_SUCCEEDED : Payment::STATUS_PENDING,
                'gateway_provider' => Payment::PROVIDER_SEPAY_SANDBOX,
                'gateway_transaction_id' => null,
                'paid_at' => $isSucceeded ? $ts : null,
                'payload' => null,
                'created_at' => $ts,
                'updated_at' => $ts,
            ];

            if (count($paymentRows) === 1000) {
                DB::table('payments')->insert($paymentRows);
                $paymentRows = [];
            }
        }

        // Measure community analytics page load
        $memBefore = memory_get_usage(false);
        $start = microtime(true);

        $response = $this->actingAs($creator)->get(route('communities.manage.analytics', [
            'community' => $community,
            'timeframe' => '30d',
        ]));

        $elapsed = microtime(true) - $start;
        $memDeltaMb = (memory_get_usage(false) - $memBefore) / (1024 * 1024);

        $response->assertOk();
        $this->assertLessThan(1.0, $elapsed, sprintf('Community analytics took %.3fs with 10,000 rows.', $elapsed));
        $this->assertLessThan(32.0, $memDeltaMb, sprintf('Community analytics allocated %.2f MB.', $memDeltaMb));

        $report = $response->viewData('report');
        $this->assertSame(6000, $report['kpis']['total_visits']);
        $this->assertSame(2000, $report['kpis']['completed_orders']);
        $this->assertSame(200000000, $report['kpis']['gross_revenue']);

        // Measure platform admin 3-month (weekly) report
        $adminStart = microtime(true);
        $adminResponse = $this->actingAs($admin)->get(route('admin.reports.index', ['timeframe' => '90d']));
        $adminElapsed = microtime(true) - $adminStart;

        $adminResponse->assertOk();
        $this->assertLessThan(1.0, $adminElapsed, sprintf('Admin reports took %.3fs with 10,000 rows.', $adminElapsed));
        $this->assertSame('weekly', $adminResponse->viewData('report')['granularity']);
    }

    public function test_regular_members_and_unauthorized_users_receive_403_forbidden_on_analytics_routes(): void
    {
        $creator = User::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $community = Community::factory()->create(['creator_id' => $creator->id]);

        CommunityMembership::factory()->create([
            'community_id' => $community->id,
            'user_id' => $member->id,
            'status' => 'ACTIVE',
        ]);

        // Regular member gets 403 Forbidden on community analytics
        $this->actingAs($member)
            ->get(route('communities.manage.analytics', $community))
            ->assertForbidden();

        // Outsider gets 403 Forbidden on community analytics
        $this->actingAs($outsider)
            ->get(route('communities.manage.analytics', $community))
            ->assertForbidden();

        // Regular member gets 403 Forbidden on platform admin reports
        $this->actingAs($member)
            ->get(route('admin.reports.index'))
            ->assertForbidden();

        // Community creator (non-admin) gets 403 Forbidden on platform admin reports
        $this->actingAs($creator)
            ->get(route('admin.reports.index'))
            ->assertForbidden();

        // Guest is redirected to login
        auth()->logout();
        $this->get(route('communities.manage.analytics', $community))->assertRedirect(route('login'));
        $this->get(route('admin.reports.index'))->assertRedirect(route('login'));
    }
}
