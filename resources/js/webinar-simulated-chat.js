const MAX_MESSAGE_LENGTH = 500;
const MAX_SENDER_NAME_LENGTH = 80;
const MAX_VIEWERS_CEILING = 100000;

const AVATAR_COLOR_CLASSES = [
    'bg-brand-soft text-brand border-brand/20',
    'bg-sky-50 text-sky-700 border-sky-200',
    'bg-amber-50 text-amber-800 border-amber-200',
    'bg-emerald-50 text-emerald-700 border-emerald-200',
    'bg-violet-50 text-violet-700 border-violet-200',
    'bg-rose-50 text-rose-700 border-rose-200',
];

/**
 * Strictly escape HTML entities to neutralize XSS payloads (AC-05).
 *
 * @param {unknown} value
 * @returns {string}
 */
export function escapeHtml(value) {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Strip ASCII control characters and collapse excessive whitespace.
 *
 * @param {unknown} value
 * @param {number} maxLength
 * @returns {string}
 */
export function cleanText(value, maxLength) {
    if (typeof value !== 'string') {
        return '';
    }

    const cleaned = value
        .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F\u007F]+/g, '')
        .replace(/\s+/g, ' ')
        .trim();

    if (cleaned === '') {
        return '';
    }

    return Array.from(cleaned).slice(0, maxLength).join('');
}

/**
 * UTF-8 safe first-character avatar initial (preserves Vietnamese diacritics).
 *
 * @param {unknown} senderName
 * @returns {string}
 */
export function avatarInitials(senderName) {
    const cleaned = cleanText(senderName, MAX_SENDER_NAME_LENGTH);
    if (!cleaned) {
        return '?';
    }

    const chars = Array.from(cleaned);
    return (chars[0] || '?').toLocaleUpperCase();
}

/**
 * Deterministic badge styling from avatar_seed.
 *
 * @param {unknown} avatarSeed
 * @returns {string}
 */
export function avatarColor(avatarSeed) {
    const seed = String(avatarSeed ?? '');
    let hash = 0;
    for (let i = 0; i < seed.length; i += 1) {
        hash = ((hash * 31) + seed.charCodeAt(i)) >>> 0;
    }

    return AVATAR_COLOR_CLASSES[hash % AVATAR_COLOR_CLASSES.length];
}

/**
 * Format playback seconds as MM:SS or HH:MM:SS.
 *
 * @param {number} seconds
 * @returns {string}
 */
export function formatTimestamp(seconds) {
    const safe = Math.max(0, Math.floor(Number(seconds) || 0));
    const hrs = Math.floor(safe / 3600);
    const mins = Math.floor((safe % 3600) / 60);
    const secs = safe % 60;

    const pad = (n) => String(n).padStart(2, '0');
    if (hrs > 0) {
        return `${pad(hrs)}:${pad(mins)}:${pad(secs)}`;
    }

    return `${pad(mins)}:${pad(secs)}`;
}

/**
 * Compute a smooth, bounded simulated viewer count without abrupt leaps (AC-01).
 *
 * @param {{
 *   minViewers?: number,
 *   maxViewers?: number,
 *   elapsedSeconds?: number,
 *   previousCount?: number | null,
 *   maxStep?: number,
 *   seed?: number,
 * }} params
 * @returns {number}
 */
export function computeViewerCount({
    minViewers = 0,
    maxViewers = 0,
    elapsedSeconds = 0,
    previousCount = null,
    maxStep = null,
    seed = 17,
} = {}) {
    const min = Math.max(0, Math.min(MAX_VIEWERS_CEILING, Math.floor(Number(minViewers) || 0)));
    const max = Math.max(min, Math.min(MAX_VIEWERS_CEILING, Math.floor(Number(maxViewers) || min)));

    if (min === max) {
        return min;
    }

    const t = Math.max(0, Math.floor(Number(elapsedSeconds) || 0));
    const safeSeed = Math.abs(Math.floor(Number(seed) || 17));
    const spread = max - min;
    const defaultStep = Math.max(1, Math.min(5, Math.ceil(spread * 0.08)));
    const boundedStep = Math.max(1, Math.min(spread, Math.floor(Number(maxStep) || defaultStep)));

    const primary = Math.sin((t / 45.0) + (safeSeed * 0.37));
    const secondary = Math.sin((t / 13.0) + (safeSeed * 1.13)) * 0.35;
    const normalized = (primary + secondary) / 1.35;
    const ratio = Math.max(0, Math.min(1, (normalized + 1) / 2));

    const target = Math.round(min + (spread * ratio));

    if (previousCount === null || previousCount === undefined || Number.isNaN(Number(previousCount))) {
        return Math.max(min, Math.min(max, target));
    }

    const clampedPrev = Math.max(min, Math.min(max, Math.floor(Number(previousCount))));
    let delta = target - clampedPrev;
    if (Math.abs(delta) > boundedStep) {
        delta = delta > 0 ? boundedStep : -boundedStep;
    }

    return Math.max(min, Math.min(max, clampedPrev + delta));
}

/**
 * Normalize and chronologically sort scripted timeline JSON entries.
 *
 * @param {unknown} rawTimeline
 * @returns {Array<{
 *   id: string,
 *   timestamp_seconds: number,
 *   sender_name: string,
 *   avatar_seed: string,
 *   message: string,
 *   escaped_message: string,
 *   source: 'scripted',
 * }>}
 */
export function normalizeTimeline(rawTimeline) {
    if (!Array.isArray(rawTimeline)) {
        return [];
    }

    const indexed = [];
    const seenIds = new Set();
    for (let i = 0; i < rawTimeline.length && indexed.length < 500; i += 1) {
        const entry = rawTimeline[i];
        if (!entry || typeof entry !== 'object') {
            continue;
        }

        const rawTs = Number(entry.timestamp_seconds);
        if (!Number.isFinite(rawTs) || rawTs < 0) {
            continue;
        }

        const senderName = cleanText(entry.sender_name, MAX_SENDER_NAME_LENGTH);
        const message = cleanText(entry.message, MAX_MESSAGE_LENGTH);
        if (!senderName || !message) {
            continue;
        }

        const avatarSeed = cleanText(entry.avatar_seed ?? senderName, 64) || senderName;
        const baseId = typeof entry.id === 'string' && entry.id.trim() !== '' ? entry.id.trim() : `script-${i}`;
        const uniqueId = seenIds.has(baseId) ? `${baseId}-${i}` : baseId;
        seenIds.add(uniqueId);

        indexed.push({
            order: i,
            id: uniqueId,
            timestamp_seconds: Math.floor(rawTs),
            sender_name: senderName,
            avatar_seed: avatarSeed,
            message,
            escaped_message: escapeHtml(message),
            source: 'scripted',
        });
    }

    indexed.sort((a, b) => {
        if (a.timestamp_seconds !== b.timestamp_seconds) {
            return a.timestamp_seconds - b.timestamp_seconds;
        }
        return a.order - b.order;
    });

    return indexed.map(({ order: _order, ...item }) => item);
}

/**
 * Alpine.js component synchronizing simulated viewer counts and scripted chat timeline
 * with video playback without server WebSocket load (EUR-95).
 *
 * @param {object} [options]
 */
export function webinarSimulatedChat(options = {}) {
    const viewerConfig = options.viewerConfig || {};
    const minViewers = Number(viewerConfig.min_viewers ?? options.minViewers ?? 0);
    const maxViewers = Number(viewerConfig.max_viewers ?? options.maxViewers ?? minViewers);
    const maxStep = viewerConfig.max_step_per_tick ?? options.maxStep ?? null;
    const seed = Number(viewerConfig.seed ?? options.seed ?? 17);
    const tickIntervalMs = Math.max(
        1000,
        Math.min(15000, Number(viewerConfig.tick_interval_ms ?? options.tickIntervalMs ?? 3500))
    );

    const entrySeconds = Math.max(0, Math.floor(Number(options.entrySeconds ?? 0)));
    const attendeeName = cleanText(options.attendeeName ?? 'You', MAX_SENDER_NAME_LENGTH) || 'You';
    const emptyErrorMessage = typeof options.emptyErrorMessage === 'string'
        ? options.emptyErrorMessage
        : 'Please enter a message before sending.';

    const timeline = normalizeTimeline(options.timeline ?? []);
    const autoStartTimer = options.autoStartTimer !== false;
    const initialEnded = Boolean(options.ended);
    const videoSelector = typeof options.videoSelector === 'string' ? options.videoSelector : null;

    return {
        minViewers,
        maxViewers,
        currentTime: entrySeconds,
        isEnded: initialEnded,
        viewerCount: initialEnded
            ? 0
            : computeViewerCount({
                minViewers,
                maxViewers,
                elapsedSeconds: entrySeconds,
                previousCount: null,
                maxStep,
                seed,
            }),
        messages: [],
        draft: '',
        errorMessage: '',
        attendeeName,
        _timeline: timeline,
        _attendeeMessages: [],
        _attendeeSeq: 0,
        _emittedIds: new Set(),
        _timerId: null,
        _tickElapsed: entrySeconds,
        _lastViewerSyncSecond: entrySeconds,
        _mediaEl: null,
        _onTimeUpdate: null,
        _onCustomEvent: null,
        _onEndedEvent: null,

        init() {
            this.syncToTime(this.currentTime, { forceScroll: true });

            if (typeof window !== 'undefined' && autoStartTimer && !this.isEnded) {
                this._timerId = window.setInterval(() => {
                    this.tickViewerCount();
                }, tickIntervalMs);
            }

            if (typeof document !== 'undefined' && videoSelector) {
                const mediaEl = document.querySelector(videoSelector);
                if (mediaEl && typeof mediaEl.addEventListener === 'function') {
                    this._mediaEl = mediaEl;
                    this._onTimeUpdate = () => {
                        this.syncToTime(mediaEl.currentTime);
                    };
                    mediaEl.addEventListener('timeupdate', this._onTimeUpdate);
                }
            }

            if (this.$el && typeof this.$el.addEventListener === 'function') {
                this._onCustomEvent = (event) => {
                    const nextTime = event?.detail?.currentTime;
                    if (nextTime !== undefined && nextTime !== null) {
                        this.syncToTime(nextTime);
                    }
                };
                this._onEndedEvent = () => {
                    this.markEnded();
                };
                this.$el.addEventListener('webinar-timeupdate', this._onCustomEvent);
                this.$el.addEventListener('webinar-ended', this._onEndedEvent);
            }
        },

        markEnded() {
            this.isEnded = true;
            this.viewerCount = 0;
            if (this._timerId !== null && typeof window !== 'undefined') {
                window.clearInterval(this._timerId);
                this._timerId = null;
            }
        },

        destroy() {
            if (this._timerId !== null && typeof window !== 'undefined') {
                window.clearInterval(this._timerId);
                this._timerId = null;
            }
            if (this._mediaEl && this._onTimeUpdate) {
                this._mediaEl.removeEventListener('timeupdate', this._onTimeUpdate);
                this._mediaEl = null;
                this._onTimeUpdate = null;
            }
            if (this.$el && this._onCustomEvent) {
                this.$el.removeEventListener('webinar-timeupdate', this._onCustomEvent);
                this._onCustomEvent = null;
            }
            if (this.$el && this._onEndedEvent) {
                this.$el.removeEventListener('webinar-ended', this._onEndedEvent);
                this._onEndedEvent = null;
            }
        },

        /**
         * Synchronize displayed messages with playback timestamp.
         * Never exposes messages with timestamp_seconds > currentTime (AC-02, AC-04).
         */
        syncToTime(seconds, { forceScroll = false } = {}) {
            const safeSeconds = Math.max(0, Math.floor(Number(seconds) || 0));
            const rewound = safeSeconds < this.currentTime;
            this.currentTime = safeSeconds;
            this._tickElapsed = Math.max(this._tickElapsed, safeSeconds);

            let changed = false;

            if (rewound) {
                // On seek backward, rebuild visible feed strictly <= safeSeconds so future messages never linger.
                const nextScripted = this._timeline.filter((item) => item.timestamp_seconds <= safeSeconds);
                const nextAttendee = this._attendeeMessages.filter((item) => item.timestamp_seconds <= safeSeconds);
                this._emittedIds = new Set(nextScripted.map((item) => item.id));
                this.messages = [...nextScripted, ...nextAttendee].sort(
                    (a, b) => a.timestamp_seconds - b.timestamp_seconds
                );
                changed = true;
            } else {
                for (let i = 0; i < this._timeline.length; i += 1) {
                    const item = this._timeline[i];
                    if (item.timestamp_seconds > safeSeconds) {
                        break;
                    }
                    if (!this._emittedIds.has(item.id)) {
                        this._emittedIds.add(item.id);
                        this.messages.push(item);
                        changed = true;
                    }
                }
            }

            if (!this.isEnded) {
                const minViewerStepSeconds = Math.max(1, Math.round(tickIntervalMs / 1000));
                if (rewound || Math.abs(safeSeconds - this._lastViewerSyncSecond) >= minViewerStepSeconds) {
                    this._lastViewerSyncSecond = safeSeconds;
                    this.viewerCount = computeViewerCount({
                        minViewers,
                        maxViewers,
                        elapsedSeconds: safeSeconds,
                        previousCount: this.viewerCount,
                        maxStep,
                        seed,
                    });
                }
            }

            if (changed || forceScroll) {
                this.scrollToBottom(forceScroll);
            }
        },

        /**
         * Advance the organic viewer counter by one interval tick (AC-01).
         */
        tickViewerCount() {
            if (this.isEnded) {
                this.viewerCount = 0;
                return 0;
            }
            this._tickElapsed += Math.max(1, Math.round(tickIntervalMs / 1000));
            this.viewerCount = computeViewerCount({
                minViewers,
                maxViewers,
                elapsedSeconds: this._tickElapsed,
                previousCount: this.viewerCount,
                maxStep,
                seed,
            });

            return this.viewerCount;
        },

        /**
         * Submit a real attendee message and interleave it seamlessly into the stream (AC-03, AC-05).
         */
        submitAttendeeMessage(overrideText = null) {
            const rawInput = overrideText !== null ? overrideText : this.draft;
            const cleaned = cleanText(rawInput, MAX_MESSAGE_LENGTH);

            if (!cleaned) {
                this.errorMessage = emptyErrorMessage;
                return null;
            }

            this.errorMessage = '';
            this._attendeeSeq += 1;

            const entry = {
                id: `attendee-${this._attendeeSeq}`,
                timestamp_seconds: this.currentTime,
                sender_name: this.attendeeName,
                avatar_seed: this.attendeeName,
                message: cleaned,
                escaped_message: escapeHtml(cleaned),
                source: 'attendee',
            };

            this._attendeeMessages.push(entry);
            this.messages.push(entry);

            if (overrideText === null) {
                this.draft = '';
            }

            this.scrollToBottom(true);

            if (this.$dispatch) {
                this.$dispatch('webinar-attendee-message', entry);
            }

            return entry;
        },

        scrollToBottom(force = false) {
            const container = this.$refs?.feed;
            if (!container) {
                return;
            }

            const distanceFromBottom = container.scrollHeight - container.scrollTop - container.clientHeight;
            const shouldScroll = force || distanceFromBottom <= 96;
            if (!shouldScroll) {
                return;
            }

            const prefersReduced = typeof window !== 'undefined'
                && typeof window.matchMedia === 'function'
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            const applyScroll = () => {
                if (typeof container.scrollTo === 'function') {
                    container.scrollTo({
                        top: container.scrollHeight,
                        behavior: prefersReduced ? 'auto' : 'smooth',
                    });
                } else {
                    container.scrollTop = container.scrollHeight;
                }
            };

            if (typeof this.$nextTick === 'function') {
                this.$nextTick(applyScroll);
            } else {
                applyScroll();
            }
        },

        avatarInitials,
        avatarColor,
        formatTimestamp,
        escapeHtml,
    };
}
