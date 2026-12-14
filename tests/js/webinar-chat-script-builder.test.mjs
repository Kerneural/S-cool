import assert from 'node:assert/strict';
import test from 'node:test';
import {
    formatSecondsToTimeInput,
    jsonPayloadToRows,
    parseTimeInputToSeconds,
    rowsToJsonPayload,
    slugifySeed,
    webinarChatScriptBuilder,
} from '../../resources/js/webinar-chat-script-builder.js';

test('EUR-99: parseTimeInputToSeconds and formatSecondsToTimeInput handle mm:ss, hh:mm:ss, raw seconds, and bounds', () => {
    assert.equal(parseTimeInputToSeconds('00:10'), 10);
    assert.equal(parseTimeInputToSeconds('1:30'), 90);
    assert.equal(parseTimeInputToSeconds('01:02:05'), 3725);
    assert.equal(parseTimeInputToSeconds('45'), 45);
    assert.equal(parseTimeInputToSeconds(-20), 0);
    assert.equal(parseTimeInputToSeconds('not-a-time'), 0);

    assert.equal(formatSecondsToTimeInput(10), '00:10');
    assert.equal(formatSecondsToTimeInput(90), '01:30');
    assert.equal(formatSecondsToTimeInput(3725), '01:02:05');
    assert.equal(slugifySeed('Đặng Phương Thảo'), 'dang-phuong-thao');
    assert.equal(slugifySeed('   '), 'attendee');
});

test('EUR-99 AC-01: visual builder adds, removes, inserts sample rows, omits blank rows, and sorts chronologically', () => {
    const builder = webinarChatScriptBuilder({ initialJson: '' });
    assert.equal(builder.rows.length, 0);
    assert.equal(builder.jsonText, '');
    assert.equal(builder.showAdvancedJson, false);

    builder.insertSample();
    assert.equal(builder.rows.length, 3);
    const parsedSample = JSON.parse(builder.jsonText);
    assert.equal(parsedSample.length, 3);
    assert.deepEqual(parsedSample.map((m) => m.timestamp_seconds), [10, 30, 60]);

    // Add a blank row — blank row must be omitted from serialized JSON
    builder.addRow();
    assert.equal(builder.rows.length, 4);
    assert.equal(builder.rows[3].time, '01:20');
    assert.equal(JSON.parse(builder.jsonText).length, 3);

    // Fill the new row with an earlier timestamp to verify chronological sort
    builder.rows[3].time = '00:05';
    builder.rows[3].sender_name = 'Tuấn Kiệt';
    builder.rows[3].message = 'Vào sớm hóng buổi chia sẻ!';
    builder.syncFromRows();

    const sorted = JSON.parse(builder.jsonText);
    assert.equal(sorted.length, 4);
    assert.equal(sorted[0].timestamp_seconds, 5);
    assert.equal(sorted[0].avatar_seed, 'tuan-kiet');

    // Remove all rows -> empty string payload
    while (builder.rows.length > 0) {
        builder.removeRow(0);
    }
    assert.equal(builder.jsonText, '');
});

test('EUR-99 AC-02 & AC-03: reloads persisted JSON, syncs advanced JSON bidirectionally, and preserves rows on syntax error', () => {
    const persisted = JSON.stringify([
        { timestamp_seconds: 15, sender_name: 'An', avatar_seed: 'an-custom', message: 'Xin chào!' },
    ]);

    const builder = webinarChatScriptBuilder({
        initialJson: persisted,
        invalidJsonMessage: 'JSON lỗi',
    });

    assert.equal(builder.rows.length, 1);
    assert.equal(builder.rows[0].time, '00:15');
    assert.equal(builder.rows[0].avatar_seed, 'an-custom');
    assert.equal(builder.showAdvancedJson, false);
    assert.equal(builder.jsonError, '');

    // Malformed manual edit in advanced JSON preserves existing visual rows and shows warning
    builder.jsonText = '[{"timestamp_seconds": 15, broken';
    builder.syncFromAdvancedJson();
    assert.equal(builder.jsonError, 'JSON lỗi');
    assert.equal(builder.rows.length, 1);
    assert.equal(builder.rows[0].sender_name, 'An');

    // Fixing advanced JSON syncs back into visual rows and clears error
    builder.jsonText = JSON.stringify([
        { timestamp_seconds: 95, sender_name: 'Bình', message: 'Cập nhật từ JSON' },
    ]);
    builder.syncFromAdvancedJson();
    assert.equal(builder.jsonError, '');
    assert.equal(builder.rows.length, 1);
    assert.equal(builder.rows[0].time, '01:35');
    assert.equal(builder.rows[0].sender_name, 'Bình');

    // Malformed initialJson (e.g., from Laravel old() after validation fail) auto-opens advanced JSON without losing raw text
    const brokenInit = webinarChatScriptBuilder({
        initialJson: '{bad json',
        invalidJsonMessage: 'JSON lỗi',
    });
    assert.equal(brokenInit.showAdvancedJson, true);
    assert.equal(brokenInit.jsonError, 'JSON lỗi');
    assert.equal(brokenInit.jsonText, '{bad json');

    // Edge case: jsonPayloadToRows rejects non-array JSON objects and rows with empty message are omitted
    assert.equal(jsonPayloadToRows('{"foo":"bar"}').error, true);
    assert.equal(rowsToJsonPayload([{ time: '00:10', sender_name: '', message: '' }]), '');
    assert.equal(rowsToJsonPayload([{ time: '00:10', sender_name: 'Minh Anh', message: '   ' }]), '');

    // QA regression: insertSample appends when rows already exist instead of wiping owner input
    const existing = webinarChatScriptBuilder({ initialJson: persisted });
    existing.insertSample();
    assert.equal(existing.rows.length, 4);
    assert.equal(existing.rows[0].sender_name, 'An');
});
