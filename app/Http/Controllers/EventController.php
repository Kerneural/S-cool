<?php

namespace App\Http\Controllers;

use App\Models\Community;
use App\Models\Event;
use App\Services\AutomatedWebinarSyncService;
use App\Services\WebinarSimulatedEngagementService;
use App\Support\EventWallTime;
use Carbon\Carbon;
use Closure;
use DateTimeZone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EventController extends Controller
{
    public function index(Request $request, Community $community): View
    {
        Gate::authorize('viewAny', [Event::class, $community]);

        // 1. Validate view parameter (allowlist: month|list, default: list)
        $view = $request->query('view', 'list');
        if (! is_string($view) || ! in_array($view, ['month', 'list'], true)) {
            throw ValidationException::withMessages([
                'view' => __('The selected view is invalid.'),
            ]);
        }

        // 2. Validate display_timezone parameter (default: Asia/Ho_Chi_Minh)
        $displayTimezone = $request->query('display_timezone', 'Asia/Ho_Chi_Minh');
        if (! is_string($displayTimezone) || ! in_array($displayTimezone, DateTimeZone::listIdentifiers(), true)) {
            throw ValidationException::withMessages([
                'display_timezone' => __('The selected timezone is invalid.'),
            ]);
        }

        // 3. Validate month parameter (strict YYYY-MM)
        $nowInZone = Carbon::now($displayTimezone);
        $month = $request->query('month');
        $hasExplicitMonth = $month !== null;

        if ($hasExplicitMonth) {
            if (! is_string($month) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                throw ValidationException::withMessages([
                    'month' => __('The selected month must be in YYYY-MM format.'),
                ]);
            }
        } else {
            $month = $nowInZone->format('Y-m');
        }

        $startOfMonth = Carbon::createFromFormat('!Y-m-d H:i:s', "{$month}-01 00:00:00", $displayTimezone);
        $endOfMonth = $startOfMonth->copy()->endOfMonth();
        $startUtc = $startOfMonth->copy()->setTimezone('UTC');
        $endUtc = $endOfMonth->copy()->setTimezone('UTC');

        $prevMonth = $startOfMonth->copy()->subMonth()->format('Y-m');
        $nextMonth = $startOfMonth->copy()->addMonth()->format('Y-m');
        $monthLabel = $startOfMonth->locale(app()->getLocale())->translatedFormat('F Y');

        $eventsQuery = $community->events()
            ->with('creator:id,name');

        if ($view === 'month' || $hasExplicitMonth) {
            $eventsQuery->where('starts_at', '<=', $endUtc)
                ->where('ends_at', '>=', $startUtc);
        }

        $eventsQuery->orderBy('starts_at')->orderBy('id');

        $calendarGrid = [];
        $hasMoreEvents = false;
        if ($view === 'month') {
            // Fetch up to 101 events to detect overflow without unbounded payload
            $rawEvents = $eventsQuery->take(101)->get();
            $hasMoreEvents = $rawEvents->count() > 100;
            $events = $rawEvents->slice(0, 100);

            $daysInMonth = $startOfMonth->daysInMonth;
            $startOfWeekIso = $startOfMonth->dayOfWeekIso; // 1 = Mon, 7 = Sun
            $leadingEmptyDays = $startOfWeekIso - 1;

            $days = [];
            for ($i = 0; $i < $leadingEmptyDays; $i++) {
                $days[] = null;
            }

            for ($d = 1; $d <= $daysInMonth; $d++) {
                $dateStr = sprintf('%s-%02d', $month, $d);
                $dayStart = Carbon::createFromFormat('!Y-m-d H:i:s', "{$dateStr} 00:00:00", $displayTimezone);
                $dayEnd = Carbon::createFromFormat('!Y-m-d H:i:s', "{$dateStr} 23:59:59", $displayTimezone);

                $dayEvents = $events->filter(function (Event $event) use ($dayStart, $dayEnd, $displayTimezone): bool {
                    $startInTz = $event->startsAtInTimezone($displayTimezone);
                    $endInTz = $event->endsAtInTimezone($displayTimezone);

                    return $startInTz->lte($dayEnd) && $endInTz->gte($dayStart);
                })->values();

                $days[] = [
                    'day' => $d,
                    'date' => $dateStr,
                    'is_today' => $dateStr === $nowInZone->format('Y-m-d'),
                    'events' => $dayEvents,
                ];
            }

            $remainder = count($days) % 7;
            if ($remainder > 0) {
                for ($i = 0; $i < (7 - $remainder); $i++) {
                    $days[] = null;
                }
            }

            $calendarGrid = array_chunk($days, 7);
        } else {
            $events = $eventsQuery->paginate(15)->withQueryString();
        }

        return view('communities.events.index', [
            'community' => $community,
            'events' => $events,
            'view' => $view,
            'month' => $month,
            'monthLabel' => $monthLabel,
            'prevMonth' => $prevMonth,
            'nextMonth' => $nextMonth,
            'displayTimezone' => $displayTimezone,
            'timezones' => DateTimeZone::listIdentifiers(),
            'calendarGrid' => $calendarGrid,
            'hasMoreEvents' => $hasMoreEvents,
        ]);
    }

    public function create(Community $community): View
    {
        Gate::authorize('create', [Event::class, $community]);

        return view('communities.events.create', ['community' => $community, 'timezones' => DateTimeZone::listIdentifiers()]);
    }

    public function store(Request $request, Community $community): RedirectResponse
    {
        Gate::authorize('create', [Event::class, $community]);
        $validated = $this->validateInput($request);
        DB::transaction(function () use ($request, $community, $validated): void {
            $current = Community::query()->lockForUpdate()->findOrFail($community->id);
            Gate::authorize('create', [Event::class, $current]);
            $current->events()->create(['creator_id' => $request->user()->id, ...$validated, 'status' => 'SCHEDULED']);
        }, 3);

        return redirect()->route('communities.events.index', $community)->with('status', 'event-created');
    }

    public function show(Community $community, Event $event): View
    {
        Gate::authorize('view', $event);
        $event->load('creator:id,name');

        $webinarSync = $event->isAutomatedWebinar()
            ? app(AutomatedWebinarSyncService::class)->buildSyncState($event)
            : null;

        return view('communities.events.show', compact('community', 'event', 'webinarSync'));
    }

    public function sync(Community $community, Event $event): JsonResponse
    {
        Gate::authorize('view', $event);
        abort_unless($event->isAutomatedWebinar(), 404);

        $syncState = app(AutomatedWebinarSyncService::class)->buildSyncState($event);

        return response()
            ->json($syncState)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function edit(Community $community, Event $event): View
    {
        Gate::authorize('update', $event);
        abort_if($event->isCancelled(), 400, __('Cancelled events cannot be modified.'));

        return view('communities.events.edit', ['community' => $community, 'event' => $event, 'timezones' => DateTimeZone::listIdentifiers()]);
    }

    public function update(Request $request, Community $community, Event $event): RedirectResponse
    {
        Gate::authorize('update', $event);
        $this->assertEditable($event);
        $validated = $this->validateInput($request);
        DB::transaction(function () use ($community, $event, $validated): void {
            $currentCommunity = Community::query()->lockForUpdate()->findOrFail($community->id);
            $current = $currentCommunity->events()->lockForUpdate()->findOrFail($event->id);
            $current->setRelation('community', $currentCommunity);
            Gate::authorize('update', $current);
            $this->assertEditable($current);
            $current->update($validated);
        }, 3);

        return redirect()->route('communities.events.show', [$community, $event])->with('status', 'event-updated');
    }

    public function cancel(Request $request, Community $community, Event $event): RedirectResponse
    {
        Gate::authorize('cancel', $event);
        DB::transaction(function () use ($community, $event): void {
            $currentCommunity = Community::query()->lockForUpdate()->findOrFail($community->id);
            $current = $currentCommunity->events()->lockForUpdate()->findOrFail($event->id);
            $current->setRelation('community', $currentCommunity);
            Gate::authorize('cancel', $current);
            if (! $current->isCancelled()) {
                $current->update(['status' => 'CANCELLED']);
            }
        }, 3);

        return redirect()->route('communities.events.show', [$community, $event])->with('status', 'event-cancelled');
    }

    private function assertEditable(Event $event): void
    {
        if ($event->isCancelled()) {
            throw ValidationException::withMessages(['title' => __('Cancelled events cannot be modified.')]);
        }
    }

    private function validateInput(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'event_type' => ['nullable', 'string', Rule::in([Event::TYPE_STANDARD, Event::TYPE_AUTOMATED_WEBINAR])],
            'timezone' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'starts_at' => ['required', 'string'],
            'ends_at' => ['required', 'string'],
            'meeting_url' => ['bail', 'nullable', 'string', 'url:http,https', 'max:2048', function (string $attribute, mixed $value, Closure $fail): void {
                $parts = parse_url($value);
                if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
                    $fail('The meeting link must not contain credentials.');
                }
            }],
            'webinar_video_url' => ['bail', 'required_if:event_type,'.Event::TYPE_AUTOMATED_WEBINAR, 'nullable', 'string', 'url:https', 'max:2048', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || $value === '') {
                    return;
                }
                $parts = parse_url($value);
                if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
                    $fail(__('The webinar video link must not contain credentials.'));
                }
            }],
            'min_viewers' => ['nullable', 'integer', 'min:0', 'max:'.WebinarSimulatedEngagementService::MAX_VIEWERS_CEILING],
            'max_viewers' => ['nullable', 'integer', 'gte:min_viewers', 'max:'.WebinarSimulatedEngagementService::MAX_VIEWERS_CEILING],
            'simulated_chat_script_json' => ['nullable', 'string', 'max:100000'],
        ]);
        $start = EventWallTime::toUtc($validated['starts_at'], $validated['timezone'], 'starts_at');
        $end = EventWallTime::toUtc($validated['ends_at'], $validated['timezone'], 'ends_at');
        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages(['ends_at' => __('The end time must be after the start time.')]);
        }

        $eventType = $validated['event_type'] ?? Event::TYPE_STANDARD;
        $engagementService = app(WebinarSimulatedEngagementService::class);
        $simulatedViewerConfig = null;
        $simulatedChatScript = null;

        if ($eventType === Event::TYPE_AUTOMATED_WEBINAR) {
            if (isset($validated['min_viewers']) || isset($validated['max_viewers'])) {
                $min = (int) ($validated['min_viewers'] ?? 0);
                $max = (int) ($validated['max_viewers'] ?? $min);
                $simulatedViewerConfig = $engagementService->normalizeViewerConfig([
                    'min_viewers' => $min,
                    'max_viewers' => max($min, $max),
                ]);
            }

            $rawJson = is_string($validated['simulated_chat_script_json'] ?? null)
                ? trim($validated['simulated_chat_script_json'])
                : '';

            if ($rawJson !== '') {
                $decoded = json_decode($rawJson, true);
                if (! is_array($decoded) || ! array_is_list($decoded)) {
                    throw ValidationException::withMessages([
                        'simulated_chat_script_json' => __('The scripted chat timeline must be valid JSON array.'),
                    ]);
                }

                $simulatedChatScript = $engagementService->sanitizeTimeline($decoded);
            }
        }

        unset($validated['min_viewers'], $validated['max_viewers'], $validated['simulated_chat_script_json']);

        return [
            ...$validated,
            'event_type' => $eventType,
            'webinar_video_url' => $eventType === Event::TYPE_AUTOMATED_WEBINAR ? ($validated['webinar_video_url'] ?? null) : null,
            'simulated_viewer_config' => $simulatedViewerConfig,
            'simulated_chat_script' => $simulatedChatScript,
            'starts_at' => $start,
            'ends_at' => $end,
        ];
    }
}
