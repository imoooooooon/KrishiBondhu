import test from 'node:test';
import assert from 'node:assert/strict';
import { micAction, permissionHelp, requestMicrophone } from '../../public/js/market-voice.js';

test('requests only audio and releases every temporary track before speaking', async () => {
    const stopped = [];
    const devices = {
        async getUserMedia(options) {
            assert.deepEqual(options, { audio: true });
            return { getTracks: () => [1, 2].map(id => ({ stop: () => stopped.push(id) })) };
        },
    };
    assert.equal(await requestMicrophone(devices, new AbortController().signal), true);
    assert.deepEqual(stopped, [1, 2]);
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
    assert.equal(await pending, false);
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

test('microphone access can be requested even without a speech service', () => {
    assert.equal(micAction(true, false, false), 'permission');
    assert.equal(micAction(true, true, false), 'keyboard');
    assert.equal(micAction(false, false, true), 'keyboard');
});

test('a fresh Speak tap is eligible only after the microphone check', () => {
    assert.equal(micAction(true, false, true), 'permission');
    assert.equal(micAction(true, true, true), 'speak');
    assert.equal(micAction(false, true, true), 'keyboard');
});
