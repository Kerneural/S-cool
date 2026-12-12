<x-app-layout>
    <div class="py-8 sm:py-10">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <x-community-workspace :community="$community" active-tab="events" />

            <!-- Back link -->
            <div class="flex items-center justify-between">
                <a href="{{ route('communities.events.show', [$community, $event]) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-700 hover:text-brand-800 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    <span>{{ __('Back to Event') }}</span>
                </a>
            </div>

            <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 p-6 sm:p-8 space-y-6">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-extrabold text-ink tracking-tight">
                        {{ __('Edit Event') }}
                    </h1>
                    <p class="text-xs text-muted mt-1">
                        {{ $community->name }}
                    </p>
                </div>

                <form method="POST"
                      action="{{ route('communities.events.update', [$community, $event]) }}"
                      x-data="{ eventType: @js(old('event_type', $event->event_type ?? \App\Models\Event::TYPE_STANDARD)) }"
                      class="space-y-5">
                    @csrf
                    @method('PUT')

                    <div>
                        <x-input-label for="title" :value="__('Event Title')" />
                        <x-text-input id="title" name="title" type="text" class="mt-1 block w-full" :value="old('title', $event->title)" required />
                        <x-input-error :messages="$errors->get('title')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="event_type" :value="__('Event Type')" />
                        <select id="event_type" name="event_type" x-model="eventType" class="mt-1 block w-full border-slate-300 focus:border-brand-500 focus:ring-brand-500 rounded-xl shadow-xs text-sm text-ink p-2.5">
                            <option value="{{ \App\Models\Event::TYPE_STANDARD }}">{{ __('Standard Live Event') }}</option>
                            <option value="{{ \App\Models\Event::TYPE_AUTOMATED_WEBINAR }}">{{ __('Automated Scheduled Webinar') }}</option>
                        </select>
                        <x-input-error :messages="$errors->get('event_type')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="timezone" :value="__('Event Timezone (IANA)')" />
                        <select id="timezone" name="timezone" class="mt-1 block w-full border-slate-300 focus:border-brand-500 focus:ring-brand-500 rounded-xl shadow-xs text-sm text-ink p-2.5" required>
                            @foreach ($timezones as $tz)
                                <option value="{{ $tz }}" {{ old('timezone', $event->timezone) === $tz ? 'selected' : '' }}>
                                    {{ $tz }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('timezone')" class="mt-2" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <x-input-label for="starts_at" :value="__('Starts At (Local Time)')" />
                            <x-text-input id="starts_at" name="starts_at" type="datetime-local" class="mt-1 block w-full" :value="old('starts_at', $event->localStartsAt()->format('Y-m-d\TH:i'))" required />
                            <x-input-error :messages="$errors->get('starts_at')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="ends_at" :value="__('Ends At (Local Time)')" />
                            <x-text-input id="ends_at" name="ends_at" type="datetime-local" class="mt-1 block w-full" :value="old('ends_at', $event->localEndsAt()->format('Y-m-d\TH:i'))" required />
                            <x-input-error :messages="$errors->get('ends_at')" class="mt-2" />
                        </div>
                    </div>

                    <div x-show="eventType === '{{ \App\Models\Event::TYPE_AUTOMATED_WEBINAR }}'" x-cloak class="space-y-4">
                        <div>
                            <x-input-label for="webinar_video_url" :value="__('Webinar Video Source URL (HTTPS)')" />
                            <x-text-input id="webinar_video_url" name="webinar_video_url" type="url" class="mt-1 block w-full" :value="old('webinar_video_url', $event->webinar_video_url)" placeholder="https://cdn.example.com/webinars/session.mp4" x-bind:required="eventType === '{{ \App\Models\Event::TYPE_AUTOMATED_WEBINAR }}'" />
                            <p class="text-xs text-muted mt-1">{{ __('Direct HTTPS video link (MP4, WebM, or HLS .m3u8) for synchronized scheduled playback.') }}</p>
                            <x-input-error :messages="$errors->get('webinar_video_url')" class="mt-2" />
                        </div>

                        @php
                            $existingViewerCfg = is_array($event->simulated_viewer_config) ? $event->simulated_viewer_config : [];
                            $existingChatJson = is_array($event->simulated_chat_script) && $event->simulated_chat_script !== []
                                ? json_encode($event->simulated_chat_script, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                                : '';
                        @endphp
                        <div class="p-4 rounded-xl bg-slate-50 border border-line space-y-4">
                            <p class="text-xs font-semibold text-ink">{{ __('Simulated Engagement (Optional)') }}</p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <x-input-label for="min_viewers" :value="__('Minimum Simulated Viewers')" />
                                    <x-text-input id="min_viewers" name="min_viewers" type="number" min="0" max="100000" class="mt-1 block w-full" :value="old('min_viewers', $existingViewerCfg['min_viewers'] ?? '')" placeholder="25" />
                                    <x-input-error :messages="$errors->get('min_viewers')" class="mt-2" />
                                </div>
                                <div>
                                    <x-input-label for="max_viewers" :value="__('Maximum Simulated Viewers')" />
                                    <x-text-input id="max_viewers" name="max_viewers" type="number" min="0" max="100000" class="mt-1 block w-full" :value="old('max_viewers', $existingViewerCfg['max_viewers'] ?? '')" placeholder="85" />
                                    <x-input-error :messages="$errors->get('max_viewers')" class="mt-2" />
                                </div>
                            </div>
                            <div>
                                <x-input-label for="simulated_chat_script_json" :value="__('Scripted Chat Timeline (JSON)')" />
                                <textarea id="simulated_chat_script_json" name="simulated_chat_script_json" rows="4" class="mt-1 block w-full border-slate-300 focus:border-brand-500 focus:ring-brand-500 rounded-xl shadow-xs text-xs font-mono text-ink p-3" placeholder='[{"timestamp_seconds":10,"sender_name":"Minh Anh","avatar_seed":"minh","message":"Chào mọi người!"}]'>{{ old('simulated_chat_script_json', $existingChatJson) }}</textarea>
                                <p class="text-xs text-muted mt-1">{{ __('JSON array of scripted messages with timestamp_seconds, sender_name, avatar_seed, and message.') }}</p>
                                <x-input-error :messages="$errors->get('simulated_chat_script_json')" class="mt-2" />
                            </div>
                        </div>
                    </div>

                    <div x-show="eventType !== '{{ \App\Models\Event::TYPE_AUTOMATED_WEBINAR }}'">
                        <x-input-label for="meeting_url" :value="__('External Meeting Link')" />
                        <x-text-input id="meeting_url" name="meeting_url" type="url" class="mt-1 block w-full" :value="old('meeting_url', $event->meeting_url)" placeholder="https://meet.google.com/xyz-abc-def" />
                        <x-input-error :messages="$errors->get('meeting_url')" class="mt-2" />
                    </div>

                    <div>
                        <x-input-label for="description" :value="__('Event Description')" />
                        <textarea id="description" name="description" rows="4" class="mt-1 block w-full border-slate-300 focus:border-brand-500 focus:ring-brand-500 rounded-xl shadow-xs text-sm text-ink p-3.5">{{ old('description', $event->description) }}</textarea>
                        <x-input-error :messages="$errors->get('description')" class="mt-2" />
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
                        <a href="{{ route('communities.events.show', [$community, $event]) }}" class="inline-flex items-center px-4 py-2.5 bg-white border border-slate-300 rounded-xl font-semibold text-xs text-slate-700 uppercase tracking-widest hover:bg-slate-50 active:scale-[0.98] transition shadow-xs">
                            {{ __('Cancel') }}
                        </a>
                        <x-primary-button>
                            {{ __('Save Changes') }}
                        </x-primary-button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
