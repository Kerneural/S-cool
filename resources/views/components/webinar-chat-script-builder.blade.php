@props([
    'initialJson' => '',
    'inputId' => 'simulated_chat_script_json',
    'inputName' => 'simulated_chat_script_json',
])

<div x-data="webinarChatScriptBuilder({
        initialJson: @js((string) $initialJson),
        invalidJsonMessage: @js(__('Invalid JSON syntax. Your visual rows above are preserved until the JSON is valid.')),
    })"
     class="space-y-3">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0">
            <p class="text-sm font-semibold text-ink">{{ __('Scripted Chat Messages') }}</p>
            <p class="text-xs text-muted mt-0.5">{{ __('Add messages by time so they appear automatically during the webinar. Leave empty if you do not need scripted chat.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <button type="button"
                    @click="insertSample()"
                    class="inline-flex min-h-11 items-center gap-1.5 px-3 py-2 rounded-lg border border-line bg-surface text-xs font-semibold text-ink hover:bg-slate-100 transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand">
                {{ __('Insert sample script') }}
            </button>
            <button type="button"
                    @click="addRow()"
                    class="inline-flex min-h-11 items-center gap-1.5 px-3 py-2 rounded-lg bg-brand hover:bg-brand-700 text-white text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand focus-visible:ring-offset-1">
                <span>+</span>
                <span>{{ __('Add message') }}</span>
            </button>
        </div>
    </div>

    <!-- Visual Row List (AC-01, AC-02) -->
    <div class="space-y-2.5">
        <template x-if="rows.length === 0">
            <div class="rounded-xl border border-dashed border-slate-300 bg-surface px-4 py-5 text-center text-xs text-muted">
                {{ __('No scripted messages yet. Click "Add message" or "Insert sample script" to start.') }}
            </div>
        </template>

        <template x-for="(row, index) in rows" :key="row._key">
            <div class="rounded-xl border border-line bg-surface p-3 shadow-2xs space-y-2 sm:space-y-0 sm:grid sm:grid-cols-12 sm:gap-2.5 sm:items-start">
                <div class="sm:col-span-2">
                    <label class="block text-[11px] font-semibold text-muted mb-1" x-bind:for="'chat-time-' + index">{{ __('Time (mm:ss)') }}</label>
                    <input type="text"
                           x-bind:id="'chat-time-' + index"
                           x-model="row.time"
                           @input="syncFromRows()"
                           placeholder="00:30"
                           class="block w-full min-h-11 rounded-lg border-slate-300 focus:border-brand-500 focus:ring-brand-500 text-xs font-mono text-ink" />
                </div>

                <div class="sm:col-span-3">
                    <label class="block text-[11px] font-semibold text-muted mb-1" x-bind:for="'chat-sender-' + index">{{ __('Sender name') }}</label>
                    <input type="text"
                           x-bind:id="'chat-sender-' + index"
                           x-model="row.sender_name"
                           @input="row.avatar_seed = ''; syncFromRows()"
                           maxlength="80"
                           placeholder="Minh Anh"
                           class="block w-full min-h-11 rounded-lg border-slate-300 focus:border-brand-500 focus:ring-brand-500 text-xs text-ink" />
                </div>

                <div class="sm:col-span-6">
                    <label class="block text-[11px] font-semibold text-muted mb-1" x-bind:for="'chat-msg-' + index">{{ __('Message content') }}</label>
                    <textarea x-bind:id="'chat-msg-' + index"
                              rows="2"
                              x-model="row.message"
                              @input="syncFromRows()"
                              maxlength="500"
                              placeholder="{{ __('Type a message...') }}"
                              class="block w-full min-h-11 rounded-lg border-slate-300 focus:border-brand-500 focus:ring-brand-500 text-xs text-ink leading-relaxed resize-y"></textarea>
                </div>

                <div class="sm:col-span-1 flex sm:justify-end sm:pt-5">
                    <button type="button"
                            @click="removeRow(index)"
                            aria-label="{{ __('Remove message') }}"
                            title="{{ __('Remove message') }}"
                            class="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 text-xs font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>
        </template>
    </div>

    <!-- Collapsible Advanced JSON Editor (AC-03) — Always kept in DOM for form submission -->
    <div class="pt-1">
        <button type="button"
                @click="showAdvancedJson = !showAdvancedJson"
                :aria-expanded="showAdvancedJson.toString()"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand rounded">
            <span x-text="showAdvancedJson ? @js(__('Hide advanced JSON')) : @js(__('Advanced JSON editor'))">{{ __('Advanced JSON editor') }}</span>
            <span aria-hidden="true" x-text="showAdvancedJson ? '▴' : '▾'"></span>
        </button>

        <div x-show="showAdvancedJson" x-cloak class="mt-2 space-y-1.5">
            <label for="{{ $inputId }}" class="sr-only">{{ __('Scripted Chat Timeline (JSON)') }}</label>
            <textarea id="{{ $inputId }}"
                      name="{{ $inputName }}"
                      rows="5"
                      x-model="jsonText"
                      @input="syncFromAdvancedJson()"
                      class="block w-full border-slate-300 focus:border-brand-500 focus:ring-brand-500 rounded-xl shadow-xs text-xs font-mono text-ink p-3"
                      placeholder='[{"timestamp_seconds":10,"sender_name":"Minh Anh","avatar_seed":"minh-anh","message":"Chào mọi người!"}]'></textarea>
            <p x-show="jsonError !== ''"
               x-cloak
               role="alert"
               class="text-xs font-medium text-rose-700"
               x-text="jsonError"></p>
        </div>
    </div>
</div>
