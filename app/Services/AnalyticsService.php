<?php

namespace App\Services;

use App\Models\AnalyticsVisit;
use App\Models\Community;
use App\Models\Payment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsService
{
    public const TIMEFRAME_7D = '7d';

    public const TIMEFRAME_30D = '30d';

    public const TIMEFRAME_90D = '90d';

    /**
     * Allowed timeframe options mapped to day counts.
     *
     * @var array<string, int>
     */
    private const TIMEFRAMES = [
        self::TIMEFRAME_7D => 7,
        self::TIMEFRAME_30D => 30,
        self::TIMEFRAME_90D => 90,
    ];

    /**
     * Palette aligned with design.md tokens for pie/donut slices.
     *
     * @var list<string>
     */
    private const REFERRER_COLORS = [
        '#0F766E', // brand teal
        '#0284C7', // sky-600
        '#D97706', // amber-600
        '#7C3AED', // violet-600
        '#E11D48', // rose-600
        '#059669', // emerald-600
        '#64748B', // slate-500 (direct / other)
        '#94A3B8', // slate-400 (internal)
    ];

    public function normalizeTimeframe(mixed $raw): string
    {
        if (is_string($raw) && array_key_exists($raw, self::TIMEFRAMES)) {
            return $raw;
        }

        return self::TIMEFRAME_30D;
    }

    /**
     * Build analytics payload scoped to a single community.
     *
     * @return array<string, mixed>
     */
    public function forCommunity(Community $community, string $timeframe): array
    {
        return $this->buildReport($this->normalizeTimeframe($timeframe), (int) $community->id);
    }

    /**
     * Build platform-wide analytics payload for administrators.
     *
     * @return array<string, mixed>
     */
    public function forPlatform(string $timeframe): array
    {
        $normalized = $this->normalizeTimeframe($timeframe);
        $report = $this->buildReport($normalized, null);
        $report['topCommunities'] = $this->fetchTopCommunities(
            $report['startUtc'],
            $report['endUtcExclusive']
        );

        return $report;
    }

    /**
     * Core indexed SQL aggregation pipeline (single-pass GROUP BY, bounded memory).
     *
     * @return array<string, mixed>
     */
    private function buildReport(string $timeframe, ?int $communityId): array
    {
        $days = self::TIMEFRAMES[$timeframe];
        $isWeekly = $timeframe === self::TIMEFRAME_90D;

        $nowUtc = Carbon::now('UTC');
        $startUtc = $nowUtc->copy()->subDays($days - 1)->startOfDay();
        $endUtcExclusive = $nowUtc->copy()->startOfDay()->addDay();

        $startStr = $startUtc->format('Y-m-d H:i:s');
        $endStr = $endUtcExclusive->format('Y-m-d H:i:s');

        // Build contiguous date/week buckets so zero-activity periods render accurately.
        $buckets = $this->buildBuckets($startUtc, $endUtcExclusive, $isWeekly);

        $revenueByBucket = $this->aggregateRevenueByBucket($startStr, $endStr, $communityId, $isWeekly);
        $trafficByBucket = $this->aggregateTrafficByBucket($startStr, $endStr, $communityId, $isWeekly);
        $freeMembersByBucket = $this->aggregateFreeMembersByBucket($startStr, $endStr, $communityId, $isWeekly);
        $paidStudentsByBucket = $this->aggregatePaidStudentsByBucket($startStr, $endStr, $communityId, $isWeekly);
        $referrers = $this->aggregateReferrerSources($startStr, $endStr, $communityId);

        $series = [];
        $totalGrossRevenue = 0;
        $totalCompletedOrders = 0;
        $totalVisits = 0;
        $totalExternalVisits = 0;
        $totalNewFreeMembers = 0;
        $totalNewPaidStudents = 0;

        foreach ($buckets as $key => $meta) {
            $rev = $revenueByBucket[$key] ?? ['gross_revenue' => 0, 'order_count' => 0];
            $traf = $trafficByBucket[$key] ?? ['visits' => 0, 'external_visits' => 0];
            $freeCount = $freeMembersByBucket[$key] ?? 0;
            $paidCount = $paidStudentsByBucket[$key] ?? 0;

            $totalGrossRevenue += $rev['gross_revenue'];
            $totalCompletedOrders += $rev['order_count'];
            $totalVisits += $traf['visits'];
            $totalExternalVisits += $traf['external_visits'];
            $totalNewFreeMembers += $freeCount;
            $totalNewPaidStudents += $paidCount;

            $series[] = [
                'key' => $key,
                'label' => $meta['label'],
                'short_label' => $meta['short_label'],
                'gross_revenue' => $rev['gross_revenue'],
                'order_count' => $rev['order_count'],
                'visits' => $traf['visits'],
                'external_visits' => $traf['external_visits'],
                'free_members' => $freeCount,
                'paid_students' => $paidCount,
            ];
        }

        // Snapshot totals of current active members vs distinct paid course students.
        $memberTotals = $this->fetchMemberSnapshotTotals($communityId);

        return [
            'timeframe' => $timeframe,
            'days' => $days,
            'granularity' => $isWeekly ? 'weekly' : 'daily',
            'startUtc' => $startUtc,
            'endUtcExclusive' => $endUtcExclusive,
            'kpis' => [
                'gross_revenue' => $totalGrossRevenue,
                'formatted_gross_revenue' => number_format($totalGrossRevenue, 0, ',', '.').' VND',
                'completed_orders' => $totalCompletedOrders,
                'total_visits' => $totalVisits,
                'external_visits' => $totalExternalVisits,
                'new_free_members' => $totalNewFreeMembers,
                'new_paid_students' => $totalNewPaidStudents,
                'active_free_members_total' => $memberTotals['free_members'],
                'paid_students_total' => $memberTotals['paid_students'],
            ],
            'series' => $series,
            'referrers' => $referrers,
            'charts' => [
                'traffic' => $this->buildLineChartGeometry($series, 'visits', 'external_visits'),
                'revenue' => $this->buildBarChartGeometry($series, 'gross_revenue'),
                'orders' => $this->buildBarChartGeometry($series, 'order_count'),
                'members' => $this->buildGroupedBarGeometry($series, 'free_members', 'paid_students'),
                'referrers' => $this->buildDonutChartGeometry($referrers),
            ],
        ];
    }

    /**
     * Build ordered bucket metadata for daily or weekly (ISO week / Monday-aligned) intervals.
     *
     * @return array<string, array{label: string, short_label: string}>
     */
    private function buildBuckets(Carbon $startUtc, Carbon $endUtcExclusive, bool $isWeekly): array
    {
        $buckets = [];
        $cursor = $startUtc->copy();

        if (! $isWeekly) {
            while ($cursor->lt($endUtcExclusive)) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = [
                    'label' => $cursor->format('Y-m-d'),
                    'short_label' => $cursor->format('d/m'),
                ];
                $cursor->addDay();
            }

            return $buckets;
        }

        // Weekly buckets aligned to Monday (matches MySQL DATE_SUB(DATE(ts), INTERVAL WEEKDAY(ts) DAY))
        $weekStart = $cursor->copy()->startOfWeek(Carbon::MONDAY);
        while ($weekStart->lt($endUtcExclusive)) {
            $key = $weekStart->format('Y-m-d');
            $weekEnd = $weekStart->copy()->addDays(6);
            $buckets[$key] = [
                'label' => $weekStart->format('Y-m-d').' – '.$weekEnd->format('Y-m-d'),
                'short_label' => $weekStart->format('d/m'),
            ];
            $weekStart->addWeek();
        }

        return $buckets;
    }

    private function bucketSqlExpression(string $columnExpr, bool $isWeekly): string
    {
        if (! $isWeekly) {
            return "DATE({$columnExpr})";
        }

        return "DATE_FORMAT(DATE_SUB(DATE({$columnExpr}), INTERVAL WEEKDAY({$columnExpr}) DAY), '%Y-%m-%d')";
    }

    /**
     * Aggregate gross revenue and completed order counts from SUCCEEDED payments.
     *
     * @return array<string, array{gross_revenue: int, order_count: int}>
     */
    private function aggregateRevenueByBucket(string $startStr, string $endStr, ?int $communityId, bool $isWeekly): array
    {
        $tsExpr = 'COALESCE(paid_at, created_at)';
        $bucketExpr = $this->bucketSqlExpression($tsExpr, $isWeekly);

        $query = DB::table('payments')
            ->selectRaw("{$bucketExpr} AS bucket_key, COUNT(*) AS order_count, COALESCE(SUM(amount), 0) AS gross_revenue")
            ->where('status', Payment::STATUS_SUCCEEDED)
            ->where(function ($q) use ($startStr, $endStr): void {
                // Index-friendly range filter on paid_at OR (paid_at IS NULL AND created_at)
                $q->where(function ($paid) use ($startStr, $endStr): void {
                    $paid->whereNotNull('paid_at')
                        ->where('paid_at', '>=', $startStr)
                        ->where('paid_at', '<', $endStr);
                })->orWhere(function ($fallback) use ($startStr, $endStr): void {
                    $fallback->whereNull('paid_at')
                        ->where('created_at', '>=', $startStr)
                        ->where('created_at', '<', $endStr);
                });
            });

        if ($communityId !== null) {
            $query->where('community_id', $communityId);
        }

        $rows = $query->groupBy('bucket_key')->orderBy('bucket_key')->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->bucket_key] = [
                'gross_revenue' => (int) $row->gross_revenue,
                'order_count' => (int) $row->order_count,
            ];
        }

        return $result;
    }

    /**
     * Aggregate daily/weekly traffic visits and external-referrer visits.
     *
     * @return array<string, array{visits: int, external_visits: int}>
     */
    private function aggregateTrafficByBucket(string $startStr, string $endStr, ?int $communityId, bool $isWeekly): array
    {
        $bucketExpr = $this->bucketSqlExpression('visited_at', $isWeekly);

        $query = DB::table('analytics_visits')
            ->selectRaw("{$bucketExpr} AS bucket_key, COUNT(*) AS visits, SUM(CASE WHEN referrer_type = ? THEN 1 ELSE 0 END) AS external_visits", [
                AnalyticsVisit::REFERRER_EXTERNAL,
            ])
            ->where('visited_at', '>=', $startStr)
            ->where('visited_at', '<', $endStr);

        if ($communityId !== null) {
            $query->where('community_id', $communityId);
        }

        $rows = $query->groupBy('bucket_key')->orderBy('bucket_key')->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->bucket_key] = [
                'visits' => (int) $row->visits,
                'external_visits' => (int) $row->external_visits,
            ];
        }

        return $result;
    }

    /**
     * Aggregate new active community members who do not hold a paid course entitlement.
     *
     * @return array<string, int>
     */
    private function aggregateFreeMembersByBucket(string $startStr, string $endStr, ?int $communityId, bool $isWeekly): array
    {
        $bucketExpr = $this->bucketSqlExpression('m.created_at', $isWeekly);

        $query = DB::table('community_memberships as m')
            ->selectRaw("{$bucketExpr} AS bucket_key, COUNT(*) AS member_count")
            ->where('m.status', 'ACTIVE')
            ->where('m.created_at', '>=', $startStr)
            ->where('m.created_at', '<', $endStr)
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('course_entitlements as ce')
                    ->whereColumn('ce.user_id', 'm.user_id')
                    ->whereColumn('ce.community_id', 'm.community_id');
            });

        if ($communityId !== null) {
            $query->where('m.community_id', $communityId);
        }

        $rows = $query->groupBy('bucket_key')->orderBy('bucket_key')->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->bucket_key] = (int) $row->member_count;
        }

        return $result;
    }

    /**
     * Aggregate new paid course students (distinct user_id per bucket from course_entitlements).
     *
     * @return array<string, int>
     */
    private function aggregatePaidStudentsByBucket(string $startStr, string $endStr, ?int $communityId, bool $isWeekly): array
    {
        $bucketExpr = $this->bucketSqlExpression('created_at', $isWeekly);

        $query = DB::table('course_entitlements')
            ->selectRaw("{$bucketExpr} AS bucket_key, COUNT(DISTINCT user_id) AS student_count")
            ->where('created_at', '>=', $startStr)
            ->where('created_at', '<', $endStr);

        if ($communityId !== null) {
            $query->where('community_id', $communityId);
        }

        $rows = $query->groupBy('bucket_key')->orderBy('bucket_key')->get();

        $result = [];
        foreach ($rows as $row) {
            $result[(string) $row->bucket_key] = (int) $row->student_count;
        }

        return $result;
    }

    /**
     * Aggregate referral source distribution for the pie/donut chart.
     *
     * @return list<array{label: string, type: string, host: string|null, visits: int, percentage: float, color: string}>
     */
    private function aggregateReferrerSources(string $startStr, string $endStr, ?int $communityId): array
    {
        $query = DB::table('analytics_visits')
            ->selectRaw('referrer_type, referrer_host, COUNT(*) AS visits')
            ->where('visited_at', '>=', $startStr)
            ->where('visited_at', '<', $endStr);

        if ($communityId !== null) {
            $query->where('community_id', $communityId);
        }

        $rows = $query
            ->groupBy('referrer_type', 'referrer_host')
            ->orderByDesc('visits')
            ->get();

        $total = 0;
        foreach ($rows as $row) {
            $total += (int) $row->visits;
        }

        if ($total === 0) {
            return [];
        }

        $slices = [];
        $otherVisits = 0;

        foreach ($rows as $row) {
            $type = (string) $row->referrer_type;
            $host = is_string($row->referrer_host) && $row->referrer_host !== '' ? $row->referrer_host : null;
            $visits = (int) $row->visits;

            if (count($slices) < 6) {
                $label = match ($type) {
                    AnalyticsVisit::REFERRER_EXTERNAL => $host ?? __('External'),
                    AnalyticsVisit::REFERRER_INTERNAL => __('Internal navigation'),
                    default => __('Direct / Unknown'),
                };

                $slices[] = [
                    'label' => $label,
                    'type' => $type,
                    'host' => $host,
                    'visits' => $visits,
                    'percentage' => round(($visits / $total) * 100, 1),
                    'color' => self::REFERRER_COLORS[count($slices) % count(self::REFERRER_COLORS)],
                ];
            } else {
                $otherVisits += $visits;
            }
        }

        if ($otherVisits > 0) {
            $slices[] = [
                'label' => __('Other sources'),
                'type' => 'other',
                'host' => null,
                'visits' => $otherVisits,
                'percentage' => round(($otherVisits / $total) * 100, 1),
                'color' => '#94A3B8',
            ];
        }

        return $slices;
    }

    /**
     * Fetch current snapshot counts of free community members vs paid course students.
     *
     * @return array{free_members: int, paid_students: int}
     */
    private function fetchMemberSnapshotTotals(?int $communityId): array
    {
        $freeQuery = DB::table('community_memberships as m')
            ->where('m.status', 'ACTIVE')
            ->whereNotExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('course_entitlements as ce')
                    ->whereColumn('ce.user_id', 'm.user_id')
                    ->whereColumn('ce.community_id', 'm.community_id');
            });

        $paidQuery = DB::table('course_entitlements');

        if ($communityId !== null) {
            $freeQuery->where('m.community_id', $communityId);
            $paidQuery->where('community_id', $communityId);
        }

        return [
            'free_members' => (int) $freeQuery->count(),
            'paid_students' => (int) $paidQuery->distinct()->count('user_id'),
        ];
    }

    /**
     * Top communities by gross completed revenue in the selected window (platform admin view).
     *
     * @return list<array{id: int, name: string, slug: string, order_count: int, gross_revenue: int, formatted_gross_revenue: string}>
     */
    private function fetchTopCommunities(Carbon $startUtc, Carbon $endUtcExclusive): array
    {
        $startStr = $startUtc->format('Y-m-d H:i:s');
        $endStr = $endUtcExclusive->format('Y-m-d H:i:s');

        $rows = DB::table('payments as p')
            ->join('communities as c', 'c.id', '=', 'p.community_id')
            ->selectRaw('c.id, c.name, c.slug, COUNT(p.id) AS order_count, COALESCE(SUM(p.amount), 0) AS gross_revenue')
            ->where('p.status', Payment::STATUS_SUCCEEDED)
            ->where(function ($q) use ($startStr, $endStr): void {
                $q->where(function ($paid) use ($startStr, $endStr): void {
                    $paid->whereNotNull('p.paid_at')
                        ->where('p.paid_at', '>=', $startStr)
                        ->where('p.paid_at', '<', $endStr);
                })->orWhere(function ($fallback) use ($startStr, $endStr): void {
                    $fallback->whereNull('p.paid_at')
                        ->where('p.created_at', '>=', $startStr)
                        ->where('p.created_at', '<', $endStr);
                });
            })
            ->groupBy('c.id', 'c.name', 'c.slug')
            ->orderByDesc('gross_revenue')
            ->limit(10)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $gross = (int) $row->gross_revenue;
            $result[] = [
                'id' => (int) $row->id,
                'name' => (string) $row->name,
                'slug' => (string) $row->slug,
                'order_count' => (int) $row->order_count,
                'gross_revenue' => $gross,
                'formatted_gross_revenue' => number_format($gross, 0, ',', '.').' VND',
            ];
        }

        return $result;
    }

    /**
     * Precompute lightweight SVG polyline coordinates for a dual-series line chart.
     *
     * @param  list<array<string, mixed>>  $series
     * @return array<string, mixed>
     */
    private function buildLineChartGeometry(array $series, string $primaryKey, string $secondaryKey): array
    {
        $width = 640;
        $height = 220;
        $padLeft = 44;
        $padRight = 16;
        $padTop = 16;
        $padBottom = 34;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;

        $count = count($series);
        $maxVal = 1;
        foreach ($series as $point) {
            $maxVal = max($maxVal, (int) $point[$primaryKey], (int) $point[$secondaryKey]);
        }

        $primaryPoints = [];
        $secondaryPoints = [];
        $dots = [];
        $xLabels = [];
        $labelStep = max(1, (int) ceil($count / 6));

        foreach ($series as $idx => $point) {
            $x = $count > 1
                ? $padLeft + ($idx / ($count - 1)) * $plotW
                : $padLeft + ($plotW / 2);

            $pVal = (int) $point[$primaryKey];
            $sVal = (int) $point[$secondaryKey];

            $py = $padTop + $plotH - (($pVal / $maxVal) * $plotH);
            $sy = $padTop + $plotH - (($sVal / $maxVal) * $plotH);

            $primaryPoints[] = round($x, 1).','.round($py, 1);
            $secondaryPoints[] = round($x, 1).','.round($sy, 1);

            $dots[] = [
                'x' => round($x, 1),
                'py' => round($py, 1),
                'sy' => round($sy, 1),
                'label' => (string) $point['label'],
                'primary' => $pVal,
                'secondary' => $sVal,
            ];

            if ($idx % $labelStep === 0 || $idx === $count - 1) {
                $xLabels[] = [
                    'x' => round($x, 1),
                    'text' => (string) $point['short_label'],
                ];
            }
        }

        $areaPath = '';
        if ($primaryPoints !== []) {
            $firstX = $dots[0]['x'];
            $lastX = $dots[count($dots) - 1]['x'];
            $bottomY = $padTop + $plotH;
            $areaPath = 'M '.$firstX.','.$bottomY.' L '.implode(' L ', $primaryPoints).' L '.$lastX.','.$bottomY.' Z';
        }

        return [
            'width' => $width,
            'height' => $height,
            'padLeft' => $padLeft,
            'padTop' => $padTop,
            'plotW' => $plotW,
            'plotH' => $plotH,
            'maxVal' => $maxVal,
            'primaryPolyline' => implode(' ', $primaryPoints),
            'secondaryPolyline' => implode(' ', $secondaryPoints),
            'areaPath' => $areaPath,
            'dots' => $dots,
            'xLabels' => $xLabels,
            'yTicks' => [
                ['y' => $padTop, 'label' => number_format($maxVal)],
                ['y' => round($padTop + ($plotH / 2), 1), 'label' => number_format((int) round($maxVal / 2))],
                ['y' => $padTop + $plotH, 'label' => '0'],
            ],
        ];
    }

    /**
     * Precompute lightweight SVG bar coordinates for revenue or order volume.
     *
     * @param  list<array<string, mixed>>  $series
     * @return array<string, mixed>
     */
    private function buildBarChartGeometry(array $series, string $valueKey): array
    {
        $width = 640;
        $height = 220;
        $padLeft = 56;
        $padRight = 16;
        $padTop = 16;
        $padBottom = 34;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;

        $count = max(1, count($series));
        $maxVal = 1;
        foreach ($series as $point) {
            $maxVal = max($maxVal, (int) $point[$valueKey]);
        }

        $slotW = $plotW / $count;
        $barW = max(4.0, min(28.0, $slotW * 0.65));
        $bars = [];
        $xLabels = [];
        $labelStep = max(1, (int) ceil($count / 6));

        foreach ($series as $idx => $point) {
            $val = (int) $point[$valueKey];
            $barH = $val > 0 ? max(2.0, ($val / $maxVal) * $plotH) : 0.0;
            $x = $padLeft + ($idx * $slotW) + (($slotW - $barW) / 2);
            $y = $padTop + $plotH - $barH;

            $bars[] = [
                'x' => round($x, 1),
                'y' => round($y, 1),
                'w' => round($barW, 1),
                'h' => round($barH, 1),
                'value' => $val,
                'label' => (string) $point['label'],
            ];

            if ($idx % $labelStep === 0 || $idx === $count - 1) {
                $xLabels[] = [
                    'x' => round($padLeft + ($idx * $slotW) + ($slotW / 2), 1),
                    'text' => (string) $point['short_label'],
                ];
            }
        }

        return [
            'width' => $width,
            'height' => $height,
            'padLeft' => $padLeft,
            'padTop' => $padTop,
            'plotW' => $plotW,
            'plotH' => $plotH,
            'maxVal' => $maxVal,
            'bars' => $bars,
            'xLabels' => $xLabels,
            'yTicks' => [
                ['y' => $padTop, 'label' => $this->formatCompactNumber($maxVal)],
                ['y' => round($padTop + ($plotH / 2), 1), 'label' => $this->formatCompactNumber((int) round($maxVal / 2))],
                ['y' => $padTop + $plotH, 'label' => '0'],
            ],
        ];
    }

    /**
     * Precompute lightweight SVG grouped bars for free community members vs paid course students.
     *
     * @param  list<array<string, mixed>>  $series
     * @return array<string, mixed>
     */
    private function buildGroupedBarGeometry(array $series, string $firstKey, string $secondKey): array
    {
        $width = 640;
        $height = 220;
        $padLeft = 44;
        $padRight = 16;
        $padTop = 16;
        $padBottom = 34;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;

        $count = max(1, count($series));
        $maxVal = 1;
        foreach ($series as $point) {
            $maxVal = max($maxVal, (int) $point[$firstKey], (int) $point[$secondKey]);
        }

        $slotW = $plotW / $count;
        $pairW = min(32.0, $slotW * 0.72);
        $barW = max(2.5, ($pairW - 2.0) / 2);
        $groups = [];
        $xLabels = [];
        $labelStep = max(1, (int) ceil($count / 6));

        foreach ($series as $idx => $point) {
            $v1 = (int) $point[$firstKey];
            $v2 = (int) $point[$secondKey];
            $h1 = $v1 > 0 ? max(2.0, ($v1 / $maxVal) * $plotH) : 0.0;
            $h2 = $v2 > 0 ? max(2.0, ($v2 / $maxVal) * $plotH) : 0.0;

            $startX = $padLeft + ($idx * $slotW) + (($slotW - $pairW) / 2);

            $groups[] = [
                'x1' => round($startX, 1),
                'y1' => round($padTop + $plotH - $h1, 1),
                'h1' => round($h1, 1),
                'v1' => $v1,
                'x2' => round($startX + $barW + 2.0, 1),
                'y2' => round($padTop + $plotH - $h2, 1),
                'h2' => round($h2, 1),
                'v2' => $v2,
                'w' => round($barW, 1),
                'label' => (string) $point['label'],
            ];

            if ($idx % $labelStep === 0 || $idx === $count - 1) {
                $xLabels[] = [
                    'x' => round($padLeft + ($idx * $slotW) + ($slotW / 2), 1),
                    'text' => (string) $point['short_label'],
                ];
            }
        }

        return [
            'width' => $width,
            'height' => $height,
            'padLeft' => $padLeft,
            'padTop' => $padTop,
            'plotW' => $plotW,
            'plotH' => $plotH,
            'maxVal' => $maxVal,
            'groups' => $groups,
            'xLabels' => $xLabels,
            'yTicks' => [
                ['y' => $padTop, 'label' => number_format($maxVal)],
                ['y' => round($padTop + ($plotH / 2), 1), 'label' => number_format((int) round($maxVal / 2))],
                ['y' => $padTop + $plotH, 'label' => '0'],
            ],
        ];
    }

    /**
     * Precompute SVG stroke-dasharray segments for a clean donut/pie chart.
     *
     * @param  list<array{label: string, type: string, host: string|null, visits: int, percentage: float, color: string}>  $referrers
     * @return array<string, mixed>
     */
    private function buildDonutChartGeometry(array $referrers): array
    {
        $radius = 64;
        $circumference = 2 * M_PI * $radius;
        $offset = 0.0;
        $segments = [];

        foreach ($referrers as $slice) {
            $fraction = $slice['percentage'] / 100;
            $length = $fraction * $circumference;

            $segments[] = [
                'label' => $slice['label'],
                'visits' => $slice['visits'],
                'percentage' => $slice['percentage'],
                'color' => $slice['color'],
                'dashArray' => round($length, 2).' '.round($circumference, 2),
                'dashOffset' => round(-$offset, 2),
            ];

            $offset += $length;
        }

        return [
            'radius' => $radius,
            'circumference' => round($circumference, 2),
            'segments' => $segments,
        ];
    }

    private function formatCompactNumber(int $value): string
    {
        if ($value >= 1_000_000) {
            return rtrim(rtrim(number_format($value / 1_000_000, 1, '.', ''), '0'), '.').'M';
        }

        if ($value >= 1_000) {
            return rtrim(rtrim(number_format($value / 1_000, 1, '.', ''), '0'), '.').'K';
        }

        return (string) $value;
    }
}
