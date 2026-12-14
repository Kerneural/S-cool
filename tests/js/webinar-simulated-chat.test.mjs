import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';

import {
    avatarColor,
    avatarInitials,
    computeViewerCount,
    escapeHtml,
    formatTimestamp,
    normalizeTimeline,
    webinarSimulatedChat,
} from '../../resources/js/webinar-simulated-chat.js';

test('AC-01: viewer counter fluctuates naturally within min/max boundaries without abrupt leaps', () => {
    const minViewers = 45;
    const maxViewers = 120;
    const maxStep = 4;

    let current = computeViewerCount({
        minViewers,
        maxViewers,
        elapsedSeconds: 0,
        previousCount: null,
        maxStep,
        seed: 23,
    });

    assert.ok(current >= minViewers && current <= maxViewers);

    const observed = new Set([current]);
    for (let tick = 1; tick <= 120; tick += 1) {
        const next = computeViewerCount({
            minViewers,
            maxViewers,
            elapsedSeconds: tick * 3,
            previousCount: current,
            maxStep,
            seed: 23,
        });

        assert.ok(next >= minViewers && next <= maxViewers, `Out of bounds: ${next}`);
        assert.ok(Math.abs(next - current) <= maxStep, `Abrupt leap from ${current} to ${next}`);
        observed.add(next);
        current = next;
    }

    assert.ok(observed.size > 5, 'Viewer count should fluctuate organically over time');

    // Flat min === max remains constant
    assert.equal(computeViewerCount({ minViewers: 50, maxViewers: 50, elapsedSeconds: 99, previousCount: 50 }), 50);
});

test('AC-02: scripted chat messages appear chronologically at assigned timestamps and auto-scroll smoothly', () => {
    let scrolledTo = null;
    const fakeFeed = {
        scrollHeight: 600,
        scrollTop: 520,
        clientHeight: 80,
        scrollTo(opts) {
            scrolledTo = opts;
        },
    };

    const component = webinarSimulatedChat({
        viewerConfig: { min_viewers: 20, max_viewers: 40 },
        entrySeconds: 0,
        autoStartTimer: false,
        timeline: [
            { timestamp_seconds: 30, sender_name: 'Linh', avatar_seed: 'linh', message: 'Second message' },
            { timestamp_seconds: 5, sender_name: 'Minh', avatar_seed: 'minh', message: 'First message' },
            { timestamp_seconds: 60, sender_name: 'An', avatar_seed: 'an', message: 'Third message' },
        ],
    });
    component.$refs = { feed: fakeFeed };
    component.$nextTick = (cb) => cb();

    component.init();
    assert.equal(component.messages.length, 0);

    component.syncToTime(10);
    assert.deepEqual(component.messages.map((m) => m.message), ['First message']);
    assert.equal(scrolledTo?.top, 600);

    // Calling syncToTime again at same time does not duplicate
    component.syncToTime(10);
    assert.equal(component.messages.length, 1);

    component.syncToTime(35);
    assert.deepEqual(component.messages.map((m) => m.message), ['First message', 'Second message']);

    // When user scrolled up far from bottom (> 96px), do not hijack scroll position
    scrolledTo = null;
    fakeFeed.scrollTop = 100;
    component.syncToTime(65);
    assert.deepEqual(component.messages.map((m) => m.message), ['First message', 'Second message', 'Third message']);
    assert.equal(scrolledTo, null);
});

test('AC-03: real attendee submissions interleave seamlessly with active scripted chat stream', () => {
    const dispatched = [];
    const component = webinarSimulatedChat({
        viewerConfig: { min_viewers: 10, max_viewers: 25 },
        entrySeconds: 0,
        attendeeName: 'Đức Tiến',
        autoStartTimer: false,
        timeline: [
            { timestamp_seconds: 10, sender_name: 'Host', message: 'Welcome everyone!' },
            { timestamp_seconds: 40, sender_name: 'Mai', message: 'Great session!' },
        ],
    });
    component.$dispatch = (name, detail) => dispatched.push({ name, detail });
    component.init();

    component.syncToTime(20);
    assert.equal(component.messages.length, 1);

    // Empty submission is rejected cleanly
    component.draft = '   ';
    assert.equal(component.submitAttendeeMessage(), null);
    assert.notEqual(component.errorMessage, '');

    // Real attendee message interleaves at t=20s
    component.draft = '  Xin chào cả lớp!  ';
    const created = component.submitAttendeeMessage();
    assert.ok(created);
    assert.equal(created.source, 'attendee');
    assert.equal(created.timestamp_seconds, 20);
    assert.equal(created.message, 'Xin chào cả lớp!');
    assert.equal(component.draft, '');
    assert.equal(component.errorMessage, '');
    assert.equal(dispatched.length, 1);
    assert.equal(dispatched[0].name, 'webinar-attendee-message');

    // Subsequent scripted message at t=40s appends cleanly after attendee message
    component.syncToTime(45);
    assert.deepEqual(
        component.messages.map((m) => `${m.source}:${m.message}`),
        [
            'scripted:Welcome everyone!',
            'attendee:Xin chào cả lớp!',
            'scripted:Great session!',
        ]
    );
});

test('AC-04: late attendees only see chat history prior to entry timestamp without leaking future messages', () => {
    const component = webinarSimulatedChat({
        viewerConfig: { min_viewers: 30, max_viewers: 60 },
        entrySeconds: 120,
        autoStartTimer: false,
        timeline: [
            { timestamp_seconds: 15, sender_name: 'A', message: 'Past 1' },
            { timestamp_seconds: 120, sender_name: 'B', message: 'Exact entry' },
            { timestamp_seconds: 121, sender_name: 'C', message: 'Future 1' },
            { timestamp_seconds: 300, sender_name: 'D', message: 'Future 2' },
        ],
    });

    component.init();
    assert.deepEqual(component.messages.map((m) => m.message), ['Past 1', 'Exact entry']);
    assert.ok(component.messages.every((m) => m.timestamp_seconds <= 120));

    // Advance to 130 reveals Future 1 only
    component.syncToTime(130);
    assert.deepEqual(component.messages.map((m) => m.message), ['Past 1', 'Exact entry', 'Future 1']);

    // Seeking backward to 60 hides messages after 60
    component.syncToTime(60);
    assert.deepEqual(component.messages.map((m) => m.message), ['Past 1']);
});

test('AC-05: scripted and attendee messages undergo strict HTML escaping and Blade template forbids x-html', () => {
    const xssPayload = '<script>alert("xss")</script><img src=x onerror=\'steal()\'>';
    const escaped = escapeHtml(xssPayload);

    assert.equal(
        escaped,
        '&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;&lt;img src=x onerror=&#39;steal()&#39;&gt;'
    );

    const normalized = normalizeTimeline([
        { timestamp_seconds: 5, sender_name: '<b>Hacker</b>', message: xssPayload },
    ]);
    assert.equal(normalized.length, 1);
    assert.equal(normalized[0].escaped_message, escaped);

    // Verify Blade component strictly uses x-text and never x-html
    const bladePath = path.resolve(process.cwd(), 'resources/views/components/webinar-simulated-chat.blade.php');
    const bladeSource = fs.readFileSync(bladePath, 'utf8');
    assert.match(bladeSource, /x-text="item\.message"/);
    assert.match(bladeSource, /x-text="item\.sender_name"/);
    assert.doesNotMatch(bladeSource, /\bx-html\b/);
});

test('UTF-8 Vietnamese initials, avatarColor, timestamp formatting, and destroy cleanup', () => {
    assert.equal(avatarInitials('Đức Tiến'), 'Đ');
    assert.equal(avatarInitials('Ứng viên'), 'Ứ');
    assert.equal(avatarInitials('   '), '?');

    assert.equal(avatarColor('seed-a'), avatarColor('seed-a'));
    assert.equal(formatTimestamp(65), '01:05');
    assert.equal(formatTimestamp(3661), '01:01:01');

    const removedEvents = [];
    const fakeEl = {
        listeners: {},
        addEventListener(name, fn) {
            this.listeners[name] = fn;
        },
        removeEventListener(name) {
            removedEvents.push(name);
            delete this.listeners[name];
        },
    };

    const component = webinarSimulatedChat({
        viewerConfig: { min_viewers: 10, max_viewers: 20 },
        autoStartTimer: false,
        timeline: [{ timestamp_seconds: 12, sender_name: 'Lan', message: 'Hello' }],
    });
    component.$el = fakeEl;
    component.init();

    // Custom webinar-timeupdate event synchronizes chat
    fakeEl.listeners['webinar-timeupdate']({ detail: { currentTime: 15 } });
    assert.equal(component.messages.length, 1);

    component.destroy();
    assert.deepEqual(removedEvents, ['webinar-timeupdate', 'webinar-ended']);
});

test('QA regression: duplicate timeline IDs are disambiguated and 4Hz timeupdate does not jitter viewer count', () => {
    const normalized = normalizeTimeline([
        { id: 'dup', timestamp_seconds: 5, sender_name: 'A', message: 'First' },
        { id: 'dup', timestamp_seconds: 5, sender_name: 'B', message: 'Second' },
    ]);
    assert.equal(normalized.length, 2);
    assert.notEqual(normalized[0].id, normalized[1].id);

    const component = webinarSimulatedChat({
        viewerConfig: { min_viewers: 20, max_viewers: 100, tick_interval_ms: 4000, max_step_per_tick: 3 },
        entrySeconds: 0,
        autoStartTimer: false,
        timeline: normalized,
    });
    component.init();
    const initialCount = component.viewerCount;

    // Rapid 4Hz timeupdate bursts within the same 1-second window must not jitter viewerCount
    component.syncToTime(0.25);
    component.syncToTime(0.5);
    component.syncToTime(0.75);
    component.syncToTime(1.0);
    assert.equal(component.viewerCount, initialCount);

    // Both duplicate-ID messages still appear cleanly at t=5s
    component.syncToTime(5);
    assert.equal(component.messages.length, 2);

    // When webinar ends, viewerCount resets to 0 and stays 0 on further ticks
    component.markEnded();
    assert.equal(component.isEnded, true);
    assert.equal(component.viewerCount, 0);
    assert.equal(component.tickViewerCount(), 0);
});
