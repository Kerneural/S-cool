<?php

namespace App\Http\Controllers;

use App\Models\Community;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CommunityAnalyticsController extends Controller
{
    public function __construct(
        private readonly AnalyticsService $analytics
    ) {}

    /**
     * Display visual analytics and revenue dashboard for the community creator.
     */
    public function index(Request $request, Community $community): View
    {
        Gate::authorize('viewAnalytics', $community);

        $timeframe = $this->analytics->normalizeTimeframe($request->query('timeframe'));
        $report = $this->analytics->forCommunity($community, $timeframe);

        return view('communities.analytics', [
            'community' => $community,
            'report' => $report,
        ]);
    }
}
