export const DRIFT_THRESHOLD_SECONDS = 2;

export const PHASE_CANCELLED = 'CANCELLED';
export const PHASE_PRE_EVENT = 'PRE_EVENT';
export const PHASE_LIVE = 'LIVE';
export const PHASE_ENDED = 'ENDED';

/**
 * Detect whether a video URL points to an HLS (.m3u8) playlist.
 *
 * @param {unknown} url
 * @returns {boolean}
 */
export function isHlsSource(url) {
    if (typeof url !== 'string' || url.trim() === '') {
        return false;
    }

    try {
        const parsed = new URL(url.trim(), 'https://placeholder.local');
        return parsed.pathname.toLowerCase().endsWith('.m3u8');
    } catch {
        return url.trim().toLowerCase().split('?')[0].endsWith('.m3u8');
    }
}

/**
 * Compute authoritative webinar state from server UTC anchor + monotonic performance clock.
 * Immune to client system clock (Date.now) manipulation (AC-01, AC-02, AC-05).
 *
 * @param {{
 *   serverNowMs: number,
 *   anchorPerfMs: number,
 *   currentPerfMs: number,
 *   startsAtMs: number,
 *   endsAtMs: number,
 *   cancelled?: boolean,
 * }} params
 */
export function computeWebinarState({
    serverNowMs,
    anchorPerfMs,
    currentPerfMs,
    startsAtMs,
    endsAtMs,
    cancelled = false,
}) {
    const durationSeconds = Math.max(0, Math.floor((endsAtMs - startsAtMs) / 1000));

    if (cancelled) {
        return {
            phase: PHASE_CANCELLED,
            elapsedSeconds: 0,
            countdownSeconds: 0,
            remainingLiveSeconds: 0,
            durationSeconds,
            progressPercent: 0,
        };
    }

    const monotonicDeltaMs = Math.max(0, currentPerfMs - anchorPerfMs);
    const effectiveNowMs = serverNowMs + monotonicDeltaMs;

    if (effectiveNowMs < startsAtMs) {
        return {
            phase: PHASE_PRE_EVENT,
            elapsedSeconds: 0,
            countdownSeconds: Math.max(0, Math.ceil((startsAtMs - effectiveNowMs) / 1000)),
            remainingLiveSeconds: durationSeconds,
            durationSeconds,
            progressPercent: 0,
        };
    }

    if (effectiveNowMs >= endsAtMs) {
        return {
            phase: PHASE_ENDED,
            elapsedSeconds: durationSeconds,
            countdownSeconds: 0,
            remainingLiveSeconds: 0,
            durationSeconds,
            progressPercent: 100,
        };
    }

    const elapsedSeconds = Math.max(0, Math.floor((effectiveNowMs - startsAtMs) / 1000));
    const remainingLiveSeconds = Math.max(0, Math.ceil((endsAtMs - effectiveNowMs) / 1000));
    const progressPercent = durationSeconds > 0
        ? Math.min(100, Math.round((elapsedSeconds / durationSeconds) * 1000) / 10)
        : 0;

    return {
        phase: PHASE_LIVE,
        elapsedSeconds,
        countdownSeconds: 0,
        remainingLiveSeconds,
        durationSeconds,
        progressPercent,
    };
}

/**
 * Format seconds as HH:MM:SS or "D ngày HH:MM:SS".
 *
 * @param {number} totalSeconds
 * @param {string} [dayLabel]
 * @returns {string}
 */
export function formatCountdown(totalSeconds, dayLabel = 'ngày') {
    const safe = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const days = Math.floor(safe / 86400);
    const hrs = Math.floor((safe % 86400) / 3600);
    const mins = Math.floor((safe % 3600) / 60);
    const secs = safe % 60;

    const pad = (n) => String(n).padStart(2, '0');
    const hms = `${pad(hrs)}:${pad(mins)}:${pad(secs)}`;

    if (days > 0) {
        return `${days} ${dayLabel} ${hms}`;
    }

    return hms;
}

/**
 * Alpine.js component for Synchronized Automated Scheduled Webinar playback (EUR-93 & EUR-98).
 * Supports large MP4 faststart (preload="metadata") and lazy-loaded HLS (.m3u8) streams.
 *
 * @param {object} [options]
 */
export function automatedWebinarPlayer(options = {}) {
    const sync = options.sync || {};
    const perfNow = typeof options.perfNow === 'function'
        ? options.perfNow
        : () => (typeof performance !== 'undefined' && typeof performance.now === 'function'
            ? performance.now()
            : 0);

    const loadHls = typeof options.loadHls === 'function'
        ? options.loadHls
        : () => import('hls.js').then((mod) => mod.default || mod);

    const serverNowMs = Number(sync.server_now_epoch_ms ?? 0);
    const startsAtMs = Number(sync.starts_at_epoch_ms ?? 0);
    const endsAtMs = Number(sync.ends_at_epoch_ms ?? 0);
    const videoUrl = typeof sync.video_url === 'string' ? sync.video_url : '';
    const cancelled = sync.phase === PHASE_CANCELLED;
    const syncUrl = typeof options.syncUrl === 'string' && options.syncUrl !== '' ? options.syncUrl : null;
    const dayLabel = typeof options.dayLabel === 'string' && options.dayLabel !== '' ? options.dayLabel : 'ngày';
    const autoStartTimer = options.autoStartTimer !== false;

    const initialPerf = perfNow();
    const initial = computeWebinarState({
        serverNowMs,
        anchorPerfMs: initialPerf,
        currentPerfMs: initialPerf,
        startsAtMs,
        endsAtMs,
        cancelled,
    });

    return {
        phase: initial.phase,
        elapsedSeconds: initial.elapsedSeconds,
        countdownSeconds: initial.countdownSeconds,
        remainingLiveSeconds: initial.remainingLiveSeconds,
        durationSeconds: initial.durationSeconds,
        progressPercent: initial.progressPercent,

        hasJoinedRoom: false,
        isPlaying: false,
        isMuted: false,
        isBuffering: false,
        needsUnmuteOverlay: false,
        autoplayBlocked: false,
        mediaError: false,

        _videoUrl: videoUrl,
        _serverNowMs: serverNowMs,
        _startsAtMs: startsAtMs,
        _endsAtMs: endsAtMs,
        _cancelled: cancelled,
        _anchorPerfMs: initialPerf,
        _perfNow: perfNow,
        _loadHls: loadHls,
        _hls: null,
        _destroyed: false,
        _sourceAttached: false,
        _isSystemSeeking: false,
        _pendingOffset: null,
        _timerId: null,
        _onLoadedMetadata: null,
        _onSeeking: null,
        _onRateChange: null,
        _onWaiting: null,
        _onCanPlay: null,
        _onCanPlayThrough: null,
        _onPlaying: null,
        _onTimeUpdate: null,
        _lastVideoTime: -1,
        _onMediaError: null,
        _onVisibilityChange: null,

        init() {
            const video = this.$refs?.video;
            if (video && typeof video.addEventListener === 'function') {
                this._onLoadedMetadata = () => {
                    this.mediaError = false;
                    if (this.phase === PHASE_LIVE) {
                        const mediaDuration = Number(video.duration);
                        if (Number.isFinite(mediaDuration) && mediaDuration > 0 && this.elapsedSeconds >= mediaDuration) {
                            this.isBuffering = false;
                            this.phase = PHASE_ENDED;
                            this.progressPercent = 100;
                            this.stopPlayback();
                            return;
                        }
                        const target = this._pendingOffset !== null ? this._pendingOffset : this.elapsedSeconds;
                        this._pendingOffset = null;
                        this.alignVideoToOffset(target);
                        void this.attemptPlayback({ preferUnmuted: this.hasJoinedRoom });
                    }
                };
                this._onSeeking = () => {
                    this.handleSeekingEvent();
                };
                this._onRateChange = () => {
                    if (this.phase === PHASE_LIVE && Number(video.playbackRate) !== 1) {
                        video.playbackRate = 1;
                    }
                };
                this._onWaiting = () => {
                    if (this.phase === PHASE_LIVE && !this.mediaError) {
                        this.isBuffering = true;
                    }
                };
                this._onCanPlay = () => {
                    this.isBuffering = false;
                    if (this.phase === PHASE_LIVE && this.hasJoinedRoom && !this.isPlaying && !this.mediaError) {
                        const target = this._pendingOffset !== null ? this._pendingOffset : this.elapsedSeconds;
                        this._pendingOffset = null;
                        this.alignVideoToOffset(target);
                        void this.attemptPlayback({ preferUnmuted: true });
                    }
                };
                this._onCanPlayThrough = () => {
                    this.isBuffering = false;
                };
                this._onPlaying = () => {
                    this.isBuffering = false;
                    this.isPlaying = true;
                    this.autoplayBlocked = false;
                    this.mediaError = false;
                };
                this._onTimeUpdate = () => {
                    const currentTime = Number(video.currentTime) || 0;
                    const advanced = currentTime > 0 && currentTime !== this._lastVideoTime;
                    this._lastVideoTime = currentTime;
                    if (this.isBuffering && !video.paused && (advanced || (!video.seeking && (typeof video.readyState !== 'number' || video.readyState >= 2)))) {
                        this.isBuffering = false;
                    }
                };
                this._onMediaError = () => {
                    this.isBuffering = false;
                    this.isPlaying = false;
                    this.autoplayBlocked = false;
                    this.mediaError = true;
                };

                video.addEventListener('loadedmetadata', this._onLoadedMetadata);
                video.addEventListener('seeking', this._onSeeking);
                video.addEventListener('ratechange', this._onRateChange);
                video.addEventListener('waiting', this._onWaiting);
                video.addEventListener('canplay', this._onCanPlay);
                video.addEventListener('canplaythrough', this._onCanPlayThrough);
                video.addEventListener('playing', this._onPlaying);
                video.addEventListener('timeupdate', this._onTimeUpdate);
                video.addEventListener('error', this._onMediaError);
            }

            if (typeof document !== 'undefined' && typeof document.addEventListener === 'function') {
                this._onVisibilityChange = () => {
                    if (!document.hidden) {
                        void this.refreshServerClock();
                    }
                };
                document.addEventListener('visibilitychange', this._onVisibilityChange);
            }

            if (this.phase === PHASE_LIVE && video) {
                if (isHlsSource(this._videoUrl)) {
                    void this.attachMediaSource();
                } else {
                    if (this._videoUrl && video.src !== this._videoUrl) {
                        video.src = this._videoUrl;
                    }
                    this._sourceAttached = true;
                    this.alignVideoToOffset(this.elapsedSeconds);
                    void this.attemptPlayback({ preferUnmuted: false });
                }
            }

            if (typeof window !== 'undefined' && autoStartTimer) {
                this._timerId = window.setInterval(() => {
                    this.tick();
                }, 1000);
            }
        },

        destroy() {
            this._destroyed = true;
            if (this._timerId !== null && typeof window !== 'undefined') {
                window.clearInterval(this._timerId);
                this._timerId = null;
            }
            this.destroyHls();

            const video = this.$refs?.video;
            if (video && typeof video.removeEventListener === 'function') {
                if (this._onLoadedMetadata) video.removeEventListener('loadedmetadata', this._onLoadedMetadata);
                if (this._onSeeking) video.removeEventListener('seeking', this._onSeeking);
                if (this._onRateChange) video.removeEventListener('ratechange', this._onRateChange);
                if (this._onWaiting) video.removeEventListener('waiting', this._onWaiting);
                if (this._onCanPlay) video.removeEventListener('canplay', this._onCanPlay);
                if (this._onCanPlayThrough) video.removeEventListener('canplaythrough', this._onCanPlayThrough);
                if (this._onPlaying) video.removeEventListener('playing', this._onPlaying);
                if (this._onTimeUpdate) video.removeEventListener('timeupdate', this._onTimeUpdate);
                if (this._onMediaError) video.removeEventListener('error', this._onMediaError);
            }
            if (typeof document !== 'undefined' && this._onVisibilityChange) {
                document.removeEventListener('visibilitychange', this._onVisibilityChange);
            }
            this._onLoadedMetadata = null;
            this._onSeeking = null;
            this._onRateChange = null;
            this._onWaiting = null;
            this._onCanPlay = null;
            this._onCanPlayThrough = null;
            this._onPlaying = null;
            this._onTimeUpdate = null;
            this._onMediaError = null;
            this._onVisibilityChange = null;
        },

        destroyHls() {
            if (this._hls && typeof this._hls.destroy === 'function') {
                this._hls.destroy();
            }
            this._hls = null;
        },

        /**
         * Attach MP4 or lazy-loaded HLS (.m3u8) source to the video element (EUR-98 AC-02).
         */
        async attachMediaSource() {
            const video = this.$refs?.video;
            if (!video || !this._videoUrl || this._sourceAttached) {
                return;
            }

            this._sourceAttached = true;
            this.mediaError = false;

            if (!isHlsSource(this._videoUrl)) {
                if (video.src !== this._videoUrl) {
                    video.src = this._videoUrl;
                }
                return;
            }

            // Native HLS (Safari / iOS)
            if (typeof video.canPlayType === 'function' && video.canPlayType('application/vnd.apple.mpegurl') !== '') {
                video.src = this._videoUrl;
                return;
            }

            // Lazy-load hls.js only for .m3u8 URLs on non-Safari browsers
            this.isBuffering = true;
            try {
                const Hls = await this._loadHls();
                if (this._destroyed) {
                    return;
                }
                if (!Hls || typeof Hls.isSupported !== 'function' || !Hls.isSupported()) {
                    this.isBuffering = false;
                    this.mediaError = true;
                    return;
                }

                this.destroyHls();
                const hls = new Hls({
                    startPosition: -1,
                    enableWorker: true,
                });
                this._hls = hls;

                if (Hls.Events?.MANIFEST_PARSED && typeof hls.on === 'function') {
                    hls.on(Hls.Events.MANIFEST_PARSED, () => {
                        this.isBuffering = false;
                        if (this.phase === PHASE_LIVE) {
                            this.alignVideoToOffset(this.elapsedSeconds);
                            void this.attemptPlayback({ preferUnmuted: this.hasJoinedRoom });
                        }
                    });
                }

                if (Hls.Events?.LEVEL_LOADED && typeof hls.on === 'function') {
                    hls.on(Hls.Events.LEVEL_LOADED, (_event, data) => {
                        const totalDuration = Number(data?.details?.totalduration);
                        if (Number.isFinite(totalDuration) && totalDuration > 0 && this.elapsedSeconds >= totalDuration) {
                            this.isBuffering = false;
                            this.phase = PHASE_ENDED;
                            this.progressPercent = 100;
                            this.stopPlayback();
                        }
                    });
                }

                if (Hls.Events?.ERROR && typeof hls.on === 'function') {
                    hls.on(Hls.Events.ERROR, (_event, data) => {
                        if (data?.fatal) {
                            this.destroyHls();
                            this.isBuffering = false;
                            this.isPlaying = false;
                            this.autoplayBlocked = false;
                            this.mediaError = true;
                        }
                    });
                }

                hls.loadSource(this._videoUrl);
                hls.attachMedia(video);
            } catch {
                this.isBuffering = false;
                this.mediaError = true;
            }
        },

        /**
         * Advance synchronized webinar clock by one tick.
         * Handles PRE_EVENT -> LIVE -> ENDED transitions and drift correction.
         */
        tick() {
            const previousPhase = this.phase;
            const next = computeWebinarState({
                serverNowMs: this._serverNowMs,
                anchorPerfMs: this._anchorPerfMs,
                currentPerfMs: this._perfNow(),
                startsAtMs: this._startsAtMs,
                endsAtMs: this._endsAtMs,
                cancelled: this._cancelled,
            });

            this.phase = next.phase;
            this.elapsedSeconds = next.elapsedSeconds;
            this.countdownSeconds = next.countdownSeconds;
            this.remainingLiveSeconds = next.remainingLiveSeconds;
            this.durationSeconds = next.durationSeconds;
            this.progressPercent = next.progressPercent;

            const video = this.$refs?.video;

            if (previousPhase === PHASE_PRE_EVENT && this.phase === PHASE_LIVE) {
                if (video) {
                    if (isHlsSource(this._videoUrl)) {
                        void this.attachMediaSource();
                    } else {
                        if (this._videoUrl && video.src !== this._videoUrl) {
                            video.src = this._videoUrl;
                        }
                        this._sourceAttached = true;
                        this.alignVideoToOffset(this.elapsedSeconds);
                        void this.attemptPlayback({ preferUnmuted: this.hasJoinedRoom });
                    }
                }
            } else if (this.phase === PHASE_LIVE && video && !this.mediaError) {
                const isReady = typeof video.readyState !== 'number' || video.readyState >= 2;
                const isSeeking = Boolean(video.seeking);
                if (this.isBuffering && !video.paused && !isSeeking && isReady) {
                    this.isBuffering = false;
                }
                if (isReady && !isSeeking) {
                    const actual = Number(video.currentTime) || 0;
                    if (Math.abs(actual - this.elapsedSeconds) > DRIFT_THRESHOLD_SECONDS) {
                        this.alignVideoToOffset(this.elapsedSeconds);
                    }
                }
            } else if (this.phase === PHASE_ENDED && previousPhase !== PHASE_ENDED) {
                this.stopPlayback();
            }

            if (this.phase === PHASE_LIVE && this.$dispatch) {
                this.$dispatch('webinar-timeupdate', { currentTime: this.elapsedSeconds });
            }
        },

        /**
         * Enforce attendee anti-scrubbing lock (EUR-93 AC-03).
         */
        handleSeekingEvent() {
            if (this._isSystemSeeking || this.phase !== PHASE_LIVE) {
                return;
            }
            const video = this.$refs?.video;
            if (!video) {
                return;
            }
            const actual = Number(video.currentTime) || 0;
            if (Math.abs(actual - this.elapsedSeconds) > 0.5) {
                this.alignVideoToOffset(this.elapsedSeconds);
            }
        },

        /**
         * System-controlled seek to authoritative UTC elapsed offset.
         *
         * @param {number} targetSeconds
         */
        alignVideoToOffset(targetSeconds) {
            const video = this.$refs?.video;
            if (!video) {
                return;
            }

            if (typeof video.readyState === 'number' && video.readyState < 1) {
                this._pendingOffset = targetSeconds;
                return;
            }

            const maxAllowed = this.durationSeconds > 0
                ? Math.min(targetSeconds, this.durationSeconds)
                : targetSeconds;
            const mediaDuration = Number(video.duration);
            const bounded = Number.isFinite(mediaDuration) && mediaDuration > 0
                ? Math.min(maxAllowed, Math.max(0, mediaDuration - 0.25))
                : Math.max(0, maxAllowed);

            this._isSystemSeeking = true;
            try {
                video.currentTime = bounded;
            } finally {
                this._isSystemSeeking = false;
            }
        },

        /**
         * Explicit user gesture CTA ("Vào phòng phát sóng") for smooth entry even on large videos (EUR-98 AC-01).
         */
        async joinBroadcastRoom() {
            this.hasJoinedRoom = true;
            this.autoplayBlocked = false;
            this.mediaError = false;

            if (this.phase !== PHASE_LIVE) {
                return true;
            }

            await this.attachMediaSource();
            if (this.mediaError) {
                return false;
            }

            const video = this.$refs?.video;
            if (video && typeof video.readyState === 'number' && video.readyState < 2) {
                this.isBuffering = true;
                this._pendingOffset = this.elapsedSeconds;
                void this.attemptPlayback({ preferUnmuted: true });
                return true;
            }

            this.alignVideoToOffset(this.elapsedSeconds);
            return this.attemptPlayback({ preferUnmuted: true });
        },

        /**
         * Recover from broken/interrupted stream with fresh UTC clock sync (EUR-98 AC-03).
         */
        async retryPlayback() {
            this.mediaError = false;
            this.autoplayBlocked = false;
            this.isBuffering = true;
            this.destroyHls();
            this._sourceAttached = false;

            await this.refreshServerClock();
            if (this.phase !== PHASE_LIVE) {
                this.isBuffering = false;
                return false;
            }

            await this.attachMediaSource();
            if (this.mediaError) {
                return false;
            }

            const video = this.$refs?.video;
            if (video && !isHlsSource(this._videoUrl) && typeof video.load === 'function') {
                video.load();
            }

            this._pendingOffset = this.elapsedSeconds;
            return this.attemptPlayback({ preferUnmuted: this.hasJoinedRoom });
        },

        /**
         * Graceful Autoplay handler: tries requested audio mode; falls back to muted +
         * unmute overlay on NotAllowedError without media crash.
         *
         * @param {{ preferUnmuted?: boolean }} [opts]
         */
        async attemptPlayback({ preferUnmuted = false } = {}) {
            const video = this.$refs?.video;
            if (!video || typeof video.play !== 'function' || this.mediaError) {
                return false;
            }

            this.autoplayBlocked = false;
            video.muted = !preferUnmuted;
            this.isMuted = Boolean(video.muted);
            this.needsUnmuteOverlay = Boolean(video.muted);

            try {
                await video.play();
                this.isPlaying = true;
                this.isBuffering = false;
                this.autoplayBlocked = false;
                return true;
            } catch (err) {
                if (err?.name === 'AbortError') {
                    return false;
                }
                if (err?.name === 'NotSupportedError') {
                    this.isBuffering = false;
                    this.isPlaying = false;
                    this.mediaError = true;
                    return false;
                }

                // Browser blocked unmuted autoplay: fall back to muted playback + prominent unmute CTA
                video.muted = true;
                this.isMuted = true;
                this.needsUnmuteOverlay = true;

                try {
                    await video.play();
                    this.isPlaying = true;
                    this.isBuffering = false;
                    this.autoplayBlocked = false;
                    return true;
                } catch (mutedErr) {
                    if (mutedErr?.name === 'AbortError') {
                        return false;
                    }
                    this.isBuffering = false;
                    this.isPlaying = false;
                    if (mutedErr?.name === 'NotSupportedError') {
                        this.mediaError = true;
                    } else {
                        this.autoplayBlocked = true;
                    }
                    return false;
                }
            }
        },

        /**
         * Unmute broadcast on explicit attendee click ("Bật âm thanh").
         */
        async unmute() {
            const video = this.$refs?.video;
            if (!video) {
                return false;
            }

            this.hasJoinedRoom = true;
            this.autoplayBlocked = false;
            video.muted = false;
            this.isMuted = false;
            this.needsUnmuteOverlay = false;

            if (typeof video.play === 'function') {
                try {
                    await video.play();
                    this.isPlaying = true;
                    return true;
                } catch {
                    this.autoplayBlocked = true;
                    return false;
                }
            }

            return true;
        },

        toggleMute() {
            const video = this.$refs?.video;
            if (!video) {
                return;
            }
            if (video.muted) {
                void this.unmute();
            } else {
                video.muted = true;
                this.isMuted = true;
            }
        },

        stopPlayback() {
            const video = this.$refs?.video;
            if (video && typeof video.pause === 'function') {
                video.pause();
            }
            this.destroyHls();
            this.isPlaying = false;
            this.isBuffering = false;
            this.needsUnmuteOverlay = false;
            this.autoplayBlocked = false;
            if (this.$dispatch) {
                this.$dispatch('webinar-ended');
            }
        },

        async refreshServerClock() {
            if (!syncUrl || typeof fetch !== 'function') {
                return;
            }

            try {
                const response = await fetch(syncUrl, {
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!response.ok) {
                    return;
                }
                const data = await response.json();
                if (typeof data?.server_now_epoch_ms === 'number') {
                    this._serverNowMs = data.server_now_epoch_ms;
                    this._startsAtMs = Number(data.starts_at_epoch_ms ?? this._startsAtMs);
                    this._endsAtMs = Number(data.ends_at_epoch_ms ?? this._endsAtMs);
                    this._cancelled = data.phase === PHASE_CANCELLED;
                    this._anchorPerfMs = this._perfNow();
                    this.tick();
                }
            } catch {
                // Keep monotonic local anchor if network hiccups
            }
        },

        formatTime(seconds) {
            return formatCountdown(seconds, dayLabel);
        },
    };
}
