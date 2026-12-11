<?php

namespace App\Http\Requests;

use App\Services\WebinarSimulatedEngagementService;
use Illuminate\Foundation\Http\FormRequest;

class StoreWebinarSimulatedEngagementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'min_viewers' => ['required', 'integer', 'min:0', 'max:'.WebinarSimulatedEngagementService::MAX_VIEWERS_CEILING],
            'max_viewers' => ['required', 'integer', 'gte:min_viewers', 'max:'.WebinarSimulatedEngagementService::MAX_VIEWERS_CEILING],
            'max_step_per_tick' => ['nullable', 'integer', 'min:1', 'max:500'],
            'tick_interval_ms' => [
                'nullable',
                'integer',
                'min:'.WebinarSimulatedEngagementService::MIN_TICK_INTERVAL_MS,
                'max:'.WebinarSimulatedEngagementService::MAX_TICK_INTERVAL_MS,
            ],
            'seed' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'timeline' => ['present', 'array', 'max:'.WebinarSimulatedEngagementService::MAX_TIMELINE_ENTRIES],
            'timeline.*.timestamp_seconds' => ['required', 'integer', 'min:0', 'max:86400'],
            'timeline.*.sender_name' => ['required', 'string', 'min:1', 'max:'.WebinarSimulatedEngagementService::MAX_SENDER_NAME_LENGTH],
            'timeline.*.avatar_seed' => ['nullable', 'string', 'max:'.WebinarSimulatedEngagementService::MAX_AVATAR_SEED_LENGTH],
            'timeline.*.message' => ['required', 'string', 'min:1', 'max:'.WebinarSimulatedEngagementService::MAX_MESSAGE_LENGTH],
        ];
    }
}
