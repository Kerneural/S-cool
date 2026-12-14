/**
 * EUR-99: Visual Webinar Chat Script Builder (Alpine.js helper).
 *
 * Lets non-technical community owners configure scripted webinar chat messages
 * via simple visual rows (mm:ss or seconds, sender name, message) while
 * transparently serializing to the existing `simulated_chat_script_json`
 * backend contract from EUR-95.
 */

const MAX_TIMESTAMP_SECONDS = 86400;

/**
 * Parse a human-friendly time string (`mm:ss`, `hh:mm:ss`, or raw seconds)
 * into a non-negative integer number of seconds.
 *
 * @param {string|number|null|undefined} raw
 * @returns {number}
 */
export function parseTimeInputToSeconds(raw) {
    if (typeof raw === 'number') {
        if (!Number.isFinite(raw)) {
            return 0;
        }
        return Math.min(MAX_TIMESTAMP_SECONDS, Math.max(0, Math.floor(raw)));
    }

    const str = String(raw ?? '').trim();
    if (str === '') {
        return 0;
    }

    if (/^\d+$/.test(str)) {
        return Math.min(MAX_TIMESTAMP_SECONDS, Math.max(0, parseInt(str, 10)));
    }

    const parts = str.split(':').map((part) => part.trim());
    if ((parts.length === 2 || parts.length === 3) && parts.every((p) => /^\d+$/.test(p))) {
        const nums = parts.map((p) => parseInt(p, 10));
        const total = parts.length === 2
            ? (nums[0] * 60) + nums[1]
            : (nums[0] * 3600) + (nums[1] * 60) + nums[2];
        return Math.min(MAX_TIMESTAMP_SECONDS, Math.max(0, total));
    }

    const parsed = Number(str);
    if (Number.isFinite(parsed)) {
        return Math.min(MAX_TIMESTAMP_SECONDS, Math.max(0, Math.floor(parsed)));
    }

    return 0;
}

/**
 * Format seconds as `mm:ss` (or `hh:mm:ss` for >= 1 hour).
 *
 * @param {number} seconds
 * @returns {string}
 */
export function formatSecondsToTimeInput(seconds) {
    const safe = Math.min(MAX_TIMESTAMP_SECONDS, Math.max(0, Math.floor(Number(seconds) || 0)));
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
 * Derive a deterministic, safe avatar seed slug from a sender display name.
 *
 * @param {string} senderName
 * @returns {string}
 */
export function slugifySeed(senderName) {
    const normalized = String(senderName ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[đĐ]/g, 'd')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 60);

    return normalized || 'attendee';
}

/**
 * Return a ready-to-use Vietnamese sample chat script for quick onboarding.
 *
 * @returns {Array<{time: string, sender_name: string, avatar_seed: string, message: string}>}
 */
export function sampleScriptRows() {
    return [
        {
            time: '00:10',
            sender_name: 'Minh Anh',
            avatar_seed: 'minh-anh',
            message: 'Chào mọi người, âm thanh và hình ảnh rõ lắm ạ!',
        },
        {
            time: '00:30',
            sender_name: 'Hoàng Nam',
            avatar_seed: 'hoang-nam',
            message: 'Phần chia sẻ này rất dễ hiểu, cảm ơn anh/chị nhiều!',
        },
        {
            time: '01:00',
            sender_name: 'Lan Phương',
            avatar_seed: 'lan-phuong',
            message: 'Cho mình hỏi cuối buổi có gửi lại tài liệu tham khảo không ạ?',
        },
    ];
}

/**
 * Parse a raw JSON string (or already-decoded array) into visual builder rows.
 *
 * @param {string|Array|null|undefined} rawJson
 * @returns {{ rows: Array|null, error: boolean }}
 */
export function jsonPayloadToRows(rawJson) {
    if (rawJson === null || rawJson === undefined) {
        return { rows: [], error: false };
    }

    let parsed = rawJson;
    if (typeof rawJson === 'string') {
        const trimmed = rawJson.trim();
        if (trimmed === '') {
            return { rows: [], error: false };
        }
        try {
            parsed = JSON.parse(trimmed);
        } catch {
            return { rows: null, error: true };
        }
    }

    if (!Array.isArray(parsed)) {
        return { rows: null, error: true };
    }

    const rows = parsed
        .filter((item) => item && typeof item === 'object')
        .map((item) => {
            const senderName = String(item.sender_name ?? '').trim();
            const message = String(item.message ?? '').trim();
            const avatarSeed = String(item.avatar_seed ?? '').trim() || slugifySeed(senderName);
            return {
                time: formatSecondsToTimeInput(item.timestamp_seconds ?? 0),
                sender_name: senderName,
                avatar_seed: avatarSeed,
                message,
            };
        });

    return { rows, error: false };
}

/**
 * Serialize visual builder rows back to the canonical `simulated_chat_script_json`
 * contract expected by `EventController`.
 *
 * Completely blank rows (both sender and message empty) are omitted so accidental
 * empty rows never trigger backend validation failures.
 *
 * @param {Array<{time?: string|number, sender_name?: string, avatar_seed?: string, message?: string}>} rows
 * @returns {string}
 */
export function rowsToJsonPayload(rows) {
    if (!Array.isArray(rows)) {
        return '';
    }

    const items = rows
        .map((row) => {
            const senderName = String(row?.sender_name ?? '').trim();
            const message = String(row?.message ?? '').trim();
            if (message === '') {
                return null;
            }
            const explicitSeed = String(row?.avatar_seed ?? '').trim();
            return {
                timestamp_seconds: parseTimeInputToSeconds(row?.time),
                sender_name: senderName || 'Học viên',
                avatar_seed: explicitSeed || slugifySeed(senderName),
                message,
            };
        })
        .filter((item) => item !== null)
        .sort((a, b) => a.timestamp_seconds - b.timestamp_seconds);

    if (items.length === 0) {
        return '';
    }

    return JSON.stringify(items, null, 2);
}

/**
 * Alpine.js component factory for the visual webinar chat script builder.
 *
 * @param {{
 *   initialJson?: string,
 *   invalidJsonMessage?: string,
 * }} [options]
 */
export function webinarChatScriptBuilder(options = {}) {
    const initialRaw = typeof options.initialJson === 'string' ? options.initialJson : '';
    const invalidJsonMessage = typeof options.invalidJsonMessage === 'string' && options.invalidJsonMessage !== ''
        ? options.invalidJsonMessage
        : 'Invalid JSON syntax.';

    let seq = 0;
    const withKey = (row) => ({
        _key: `row-${++seq}`,
        time: row.time ?? '00:10',
        sender_name: row.sender_name ?? '',
        avatar_seed: row.avatar_seed ?? '',
        message: row.message ?? '',
    });

    const initialParsed = jsonPayloadToRows(initialRaw);

    return {
        rows: initialParsed.error ? [] : initialParsed.rows.map(withKey),
        jsonText: initialParsed.error ? initialRaw : rowsToJsonPayload(initialParsed.rows),
        showAdvancedJson: initialParsed.error,
        jsonError: initialParsed.error ? invalidJsonMessage : '',

        addRow() {
            const lastSeconds = this.rows.length > 0
                ? parseTimeInputToSeconds(this.rows[this.rows.length - 1].time) + 20
                : 10;
            this.rows.push(withKey({
                time: formatSecondsToTimeInput(lastSeconds),
                sender_name: '',
                avatar_seed: '',
                message: '',
            }));
            this.syncFromRows();
        },

        removeRow(index) {
            if (index < 0 || index >= this.rows.length) {
                return;
            }
            this.rows.splice(index, 1);
            this.syncFromRows();
        },

        insertSample() {
            const samples = sampleScriptRows().map(withKey);
            if (this.rows.length === 0) {
                this.rows = samples;
            } else {
                this.rows = [...this.rows, ...samples];
            }
            this.syncFromRows();
        },

        syncFromRows() {
            this.jsonError = '';
            this.jsonText = rowsToJsonPayload(this.rows);
        },

        syncFromAdvancedJson() {
            const parsed = jsonPayloadToRows(this.jsonText);
            if (parsed.error) {
                this.jsonError = invalidJsonMessage;
                return;
            }
            this.jsonError = '';
            this.rows = parsed.rows.map(withKey);
        },
    };
}
