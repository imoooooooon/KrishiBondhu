import test from 'node:test';
import assert from 'node:assert/strict';
import { encodeWav, hasFastSpeech, hasSpeech, permissionHelp, requestMicrophone, speechEnded } from '../../public/js/market-voice.js';

test('requests only audio and keeps the microphone open for the recording', async () => {
    let stopped = false;
    const stream = { getTracks: () => [{ stop() { stopped = true; } }] };
    const devices = {
        async getUserMedia(options) {
            assert.deepEqual(options, { audio: true });
            return stream;
        },
    };
    assert.equal(await requestMicrophone(devices, new AbortController().signal), stream);
    assert.equal(stopped, false);
});

test('closing while the permission prompt is pending prevents a late start', async () => {
    const cancel = new AbortController();
    let grant;
    let stopped = false;
    const pending = requestMicrophone({
        getUserMedia: () => new Promise(resolve => { grant = resolve; }),
    }, cancel.signal);
    cancel.abort();
    grant({ getTracks: () => [{ stop() { stopped = true; } }] });
    assert.equal(await pending, null);
    assert.equal(stopped, true);
});

test('keeps denial distinct from a missing or busy microphone', async () => {
    for (const name of ['NotAllowedError', 'NotFoundError', 'NotReadableError']) {
        const devices = { async getUserMedia() { throw new DOMException('', name); } };
        await assert.rejects(requestMicrophone(devices, new AbortController().signal), { name });
    }
});

test('selects appropriate recovery guidance for Windows, Mac, iPhone and iPad', () => {
    assert.equal(permissionHelp('(Windows NT 10.0) Chrome/130'), 'windows_mic');
    assert.equal(permissionHelp('(Macintosh) Chrome/130 Safari/537.36'), 'chrome_mac_mic');
    assert.equal(permissionHelp('(Macintosh) Version/18 Safari/605.1.15'), 'safari_mac_mic');
    assert.equal(permissionHelp('(iPhone; CPU iPhone OS 18) Safari'), 'iphone_mic');
    assert.equal(permissionHelp('(Macintosh) Safari', 5), 'iphone_mic');
    assert.equal(permissionHelp('Other'), 'site_mic');
});

const tone = (seconds, level) => Float32Array.from({ length: 16000 * seconds }, (_, i) => level * Math.sin(i / 10));

test('silence, faint noise and a short click are not sent as speech', () => {
    assert.equal(hasSpeech(new Float32Array(32000)), false);
    assert.equal(hasSpeech(tone(2, 0.005)), false);
    const click = new Float32Array(32000);
    click.set(tone(0.05, 0.8), 8000);
    assert.equal(hasSpeech(click), false);
    assert.equal(hasSpeech(new Float32Array()), false);
});

test('a short spoken word inside a quiet recording counts as speech', () => {
    const clip = new Float32Array(32000);
    clip.set(tone(0.4, 0.1), 12000);
    assert.equal(hasSpeech(clip), true);
});

test('writes a 16 kHz mono WAV and clips samples that are too loud', () => {
    const view = new DataView(encodeWav(Float32Array.from([0, 1, -2])));
    const text = (at, size) => String.fromCharCode(...new Uint8Array(view.buffer, at, size));
    assert.equal(text(0, 4) + text(8, 8) + text(36, 4), 'RIFFWAVEfmt data');
    assert.equal(view.getUint16(22, true), 1);
    assert.equal(view.getUint32(24, true), 16000);
    assert.equal(view.getUint32(40, true), 6);
    assert.deepEqual([44, 46, 48].map(at => view.getInt16(at, true)), [0, 32767, -32767]);
});

const levels = (...parts) => parts.flatMap(([count, level]) => Array(count).fill(level));

test('recording ends after the speaker stops, not before speaking or in a short pause', () => {
    assert.equal(speechEnded(levels([60, 0.001]), 900), false);
    assert.equal(speechEnded(levels([10, 0], [20, 0.2], [8, 0]), 900), false);
    assert.equal(speechEnded(levels([10, 0], [20, 0.2], [18, 0]), 900), true);
    assert.equal(speechEnded(levels([10, 0], [20, 0.2], [18, 0]), 2000), false);
});

test('recording also ends when there is steady background noise', () => {
    assert.equal(speechEnded(levels([10, 0.02], [20, 0.2], [18, 0.02]), 900), true);
});

test('only Chrome uses the fast browser speech service', () => {
    assert.equal(hasFastSpeech('(Windows NT 10.0) Chrome/130 Safari/537.36', false), true);
    assert.equal(hasFastSpeech('(Windows NT 10.0) Chrome/130 Safari/537.36', true), false);
    assert.equal(hasFastSpeech('(iPhone; CPU iPhone OS 18) Version/18 Safari', false), false);
    assert.equal(hasFastSpeech('(iPhone; CPU iPhone OS 18) CriOS/130 Safari', false), false);
});
