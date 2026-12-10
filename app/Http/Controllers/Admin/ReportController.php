<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(
        private readonly AnalyticsService $analytics
    ) {}

    /**
     * Display platform-wide visual analytics and revenue reports for administrators.
     */
    public function index(Request $request): View
    {
        $timeframe = $this->analytics->normalizeTimeframe($request->query('timeframe'));
        $report = $this->analytics->forPlatform($timeframe);

        return view('admin.reports.index', [
            'report' => $report,
        ]);
    }
}
