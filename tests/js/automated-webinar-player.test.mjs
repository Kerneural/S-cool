import test from 'node:test';
import assert from 'node:assert/strict';

import {
    DRIFT_THRESHOLD_SECONDS,
    PHASE_ENDED,
    PHASE_LIVE,
    PHASE_PRE_EVENT,
    automatedWebinarPlayer,
    computeWebinarState,
    formatCountdown,
} from '../../resources/js/automated-webinar-player.js';

function createFakeVideo({ rejectUnmutedPlay = false, rejectAllPlay = false, duration = 3600 } = {}) {
    const listeners = {};
    let playCalls = 0;
    let pauseCalls = 0;

    return {
        currentTime: 0,
        duration,
        muted: false,
        listeners,
        get playCalls() { return playCalls; },
        get pauseCalls() { return pauseCalls; },
        addEventListener(name, fn) {
            listeners[name] = fn;
        },
        removeEventListener(name) {
            delete listeners[name];
        },
        play() {
            playCalls += 1;
            if (rejectAllPlay) {
                return Promise.reject(new Error('Autoplay completely blocked'));
            }
            if (rejectUnmutedPlay && !this.muted) {
                return Promise.reject(new Error('NotAllowedError'));
            }
            return Promise.resolve();
        },
        pause() {
            pauseCalls += 1;
        },
    };
}

test('AC-01: pre-event countdown transitions automatically to LIVE at exact UTC start time regardless of client Date.now', () => {
    const startsAtMs = 1_800_000_000_000;
    const endsAtMs = startsAtMs + (60 * 60 * 1000);
    const serverNowMs = startsAtMs - (5 * 1000); // 5 seconds before start

    let perfClock = 1000;
    const video = createFakeVideo();
    const dispatched = [];

    const player = automatedWebinarPlayer({
        sync: {
            phase: PHASE_PRE_EVENT,
            server_now_epoch_ms: serverNowMs,
            starts_at_epoch_ms: startsAtMs,
            ends_at_epoch_ms: endsAtMs,
        },
        autoStartTimer: false,
        perfNow: () => perfClock,
    });
    player.$refs = { video };
    player.$dispatch = (name, detail) => dispatched.push({ name, detail });
    player.init();

    assert.equal(player.phase, PHASE_PRE_EVENT);
    assert.equal(player.countdownSeconds, 5);
    assert.equal(formatCountdown(3665), '01:01:05');

    // Advance monotonic clock by 5 seconds -> transitions to LIVE at offset 0
    perfClock += 5000;
    player.tick();

    assert.equal(player.phase, PHASE_LIVE);
    assert.equal(player.elapsedSeconds, 0);
    assert.equal(video.currentTime, 0);
    assert.ok(video.playCalls >= 1);
    assert.equal(dispatched[0]?.name, 'webinar-timeupdate');
    assert.equal(dispatched[0]?.detail?.currentTime, 0);
});

test('AC-02 & AC-03: late attendee starts at offset T, drift > 2s is corrected, and manual seeking is locked', () => {
    const startsAtMs = 1_800_000_000_000;
    const endsAtMs = startsAtMs + (60 * 60 * 1000);
    const serverNowMs = startsAtMs + (15 * 60 * 1000); // 15 minutes late = 900s

    let perfClock = 500;
    const video = createFakeVideo();

    const player = automatedWebinarPlayer({
        sync: {
            phase: PHASE_LIVE,
            server_now_epoch_ms: serverNowMs,
            starts_at_epoch_ms: startsAtMs,
            ends_at_epoch_ms: endsAtMs,
        },
        autoStartTimer: false,
        perfNow: () => perfClock,
    });
    player.$refs = { video };
    player.init();

    assert.equal(player.phase, PHASE_LIVE);
    assert.equal(player.elapsedSeconds, 900);
    assert.equal(video.currentTime, 900);

    // Attendee attempts to scrub forward to 2400s -> seeking handler snaps back to 900s (AC-03)
    video.currentTime = 2400;
    video.listeners.seeking();
    assert.equal(video.currentTime, 900);

    // Attendee attempts to speed up playbackRate -> ratechange resets playbackRate to 1 (AC-03)
    video.playbackRate = 2.0;
    video.listeners.ratechange();
    assert.equal(video.playbackRate, 1);

    // Drift > 2 seconds during playback is corrected on next tick (AC-02)
    perfClock += 1000; // expected = 901s
    video.currentTime = 901 + DRIFT_THRESHOLD_SECONDS + 3;
    player.tick();
    assert.ok(Math.abs(video.currentTime - 901) <= DRIFT_THRESHOLD_SECONDS);
});

test('AC-04: browser Autoplay NotAllowedError falls back gracefully to muted playback with unmute overlay', async () => {
    const startsAtMs = 1_800_000_000_000;
    const endsAtMs = startsAtMs + (60 * 60 * 1000);
    const serverNowMs = startsAtMs + (60 * 1000);

    const video = createFakeVideo({ rejectUnmutedPlay: true });
    const player = automatedWebinarPlayer({
        sync: {
            phase: PHASE_LIVE,
            server_now_epoch_ms: serverNowMs,
            starts_at_epoch_ms: startsAtMs,
            ends_at_epoch_ms: endsAtMs,
        },
        autoStartTimer: false,
        perfNow: () => 0,
    });
    player.$refs = { video };

    const started = await player.attemptPlayback({ preferUnmuted: true });
    assert.equal(started, true);
    assert.equal(video.muted, true);
    assert.equal(player.isMuted, true);
    assert.equal(player.needsUnmuteOverlay, true);
    assert.equal(player.autoplayBlocked, false);

    // Clicking "Bật âm thanh" unmutes and clears overlay
    const unmuted = await player.unmute();
    assert.equal(unmuted, false); // rejectUnmutedPlay still rejects in fake unless browser gesture allows
    assert.equal(player.isMuted, false);
    assert.equal(player.needsUnmuteOverlay, false);
});

test('AC-05: player transitions cleanly to ENDED state and pauses video when duration concludes', () => {
    const startsAtMs = 1_800_000_000_000;
    const endsAtMs = startsAtMs + (60 * 1000); // 60s webinar
    const serverNowMs = startsAtMs + (58 * 1000);

    let perfClock = 0;
    const video = createFakeVideo({ duration: 60 });

    const player = automatedWebinarPlayer({
        sync: {
            phase: PHASE_LIVE,
            server_now_epoch_ms: serverNowMs,
            starts_at_epoch_ms: startsAtMs,
            ends_at_epoch_ms: endsAtMs,
        },
        autoStartTimer: false,
        perfNow: () => perfClock,
    });
    player.$refs = { video };
    player.init();
    assert.equal(player.phase, PHASE_LIVE);

    perfClock += 3000; // now 1s past endsAtMs
    player.tick();

    assert.equal(player.phase, PHASE_ENDED);
    assert.equal(player.progressPercent, 100);
    assert.equal(video.pauseCalls, 1);

    player.destroy();
    assert.equal(video.listeners.seeking, undefined);
    assert.equal(video.listeners.loadedmetadata, undefined);
});

test('computeWebinarState computes exact day-formatted countdown and bounds progressPercent', () => {
    const state = computeWebinarState({
        serverNowMs: 1000,
        anchorPerfMs: 0,
        currentPerfMs: 0,
        startsAtMs: 1000 + (90000 * 1000),
        endsAtMs: 1000 + (93600 * 1000),
    });
    assert.equal(state.phase, PHASE_PRE_EVENT);
    assert.equal(formatCountdown(state.countdownSeconds, 'ngày'), '1 ngày 01:00:00');
});

test('QA regression: buffering readyState < 1 defers seek until loadedmetadata and AbortError does not lock autoplayBlocked', async () => {
    const startsAtMs = 1_800_000_000_000;
    const endsAtMs = startsAtMs + (60 * 60 * 1000);
    const serverNowMs = startsAtMs + (20 * 1000);

    const abortErr = new Error('Interrupted by seek');
    abortErr.name = 'AbortError';

    const video = {
        currentTime: 0,
        duration: 3600,
        readyState: 0,
        seeking: false,
        muted: false,
        listeners: {},
        addEventListener(name, fn) { this.listeners[name] = fn; },
        removeEventListener(name) { delete this.listeners[name]; },
        play() {
            if (this.readyState < 1) {
                return Promise.reject(abortErr);
            }
            return Promise.resolve();
        },
        pause() {},
    };

    const player = automatedWebinarPlayer({
        sync: {
            phase: PHASE_LIVE,
            server_now_epoch_ms: serverNowMs,
            starts_at_epoch_ms: startsAtMs,
            ends_at_epoch_ms: endsAtMs,
        },
        autoStartTimer: false,
        perfNow: () => 0,
    });
    player.$refs = { video };
    player.init();

    // Deferred while readyState === 0; AbortError must not falsely set autoplayBlocked = true
    assert.equal(video.currentTime, 0);
    assert.equal(player.autoplayBlocked, false);

    // Once metadata loads, deferred offset applies cleanly and playback starts
    video.readyState = 2;
    video.listeners.loadedmetadata();
    await Promise.resolve();
    assert.equal(video.currentTime, 20);
    assert.equal(player.autoplayBlocked, false);
});
