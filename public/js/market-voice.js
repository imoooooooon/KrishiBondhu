// Speech services spell the same sound in different ways: পেঁয়াজ or পেয়াজ, শসা or শশা, মুরগি or মুরগী.
// Reduce both the spoken words and the product names to one simple spelling before comparing them.
function simpleSpelling(text) {
    return text.normalize().replace(/[ঁ\u200c\u200d]/gu, '').replace(/[শষ]/gu, 'স').replace(/ণ/gu, 'ন')
        .replace(/ী/gu, 'ি').replace(/ূ/gu, 'ু').replace(/ঙ্গ/gu, 'ঙ').replace(/[ড\u09a2]\u09bc/gu, 'র')
        .replace(/[\p{P}\s]+/gu, ' ').trim();
}

const endings = ['', 'র', 'ের', 'এর', 'য়ের', 'টা', 'টার'].map(ending => ending.normalize());

// Match whole product names, including the possessive in "আলুর দাম কত?".
// match: the one product that was named. options: the products to choose from after a general word
// ("চাল", "মাছ") or after more than one product.
export function matchProduct(transcript, products) {
    const names = [];
    const general = [];
    for (const [code, { name, group, spoken = [] }] of Object.entries(products)) {
        // Turn labels like "চাল (মোটা)" and "ইলিশ (মাছ)" into spoken phrases.
        const [base, qualifier] = name.split(/ \(|\)/u);
        const phrases = qualifier ? [base + ' ' + qualifier, qualifier + ' ' + base] : [base];
        if (qualifier === 'মাছ') phrases.push(base);
        for (const phrase of [...phrases, ...spoken].map(simpleSpelling)) {
            names.push([phrase, code]);
            if (phrase.includes(' ')) names.push([phrase.replaceAll(' ', ''), code]); // "কাঁচামরিচ"
        }
        // The kind of product: "চাল" from "চাল (মোটা)", "ডিম" from "হাঁসের ডিম".
        if (group === 'fish') general.push(['মাছ', code]);
        else if (qualifier) general.push([simpleSpelling(base), code]);
        else if (base.includes(' ')) general.push([simpleSpelling(base).split(' ').at(-1), code]);
    }

    let words = ' ' + simpleSpelling(transcript) + ' ';
    const find = phrases => {
        const found = new Set();
        for (const [phrase, code] of phrases) {
            if (endings.some(ending => words.includes(' ' + phrase + ending + ' '))) found.add(code);
        }
        return [...found];
    };
    // Consume "হাঁসের ডিম" before testing "হাঁস" on its own.
    const named = new Set();
    for (const [phrase, code] of names.sort((a, b) => b[0].length - a[0].length)) {
        if (!find([[phrase, code]]).length) continue;
        named.add(code);
        for (const ending of endings) words = words.replaceAll(' ' + phrase + ending + ' ', ' ');
    }
    if (named.size === 1) return { match: [...named][0], options: [] };
    return { match: null, options: named.size ? [...named] : find(general) };
}

// Chrome lists several guesses, best first. Prefer the first one that names a product or a command.
export function bestGuess(guesses, products) {
    const understood = guess => {
        const { match, options } = matchProduct(guess, products);
        return match || options.length || voiceCommand(guess);
    };
    return guesses.find(understood) ?? guesses[0] ?? '';
}

// Only complete commands can open a page. Prices and free-form answers stay separate.
export function voiceCommand(text) {
    const words = text.normalize().replace(/[।!?.,]+$/u, '').replace(/\s+/gu, ' ').trim()
        .replace(/^আমি /u, '').replace(/ (দেখান|দেখাও|খুলুন|খোলো|খুলে দিন)$/u, '');
    const commands = {
        prices: ['বাজার দর', 'বাজারদর', 'আজকের বাজার দর', 'আজকের বাজারদর'],
        markets: ['কাছের বাজার', 'আশেপাশের বাজার', 'নিকটস্থ বাজার'],
        vets: ['পশু ডাক্তার', 'পশু চিকিৎসক', 'পশু ডাক্তার খুঁজছি', 'পশুর ডাক্তার চাই', 'পশু ডাক্তার খুঁজুন'],
        crops: ['ফসল কিনতে চাই', 'ফসলের বাজার', 'ফসল কিনব'],
        jobs: ['কাজ', 'কাজ খুঁজছি', 'কাজ খুঁজুন', 'কাজ চাই', 'কাজ খুঁজতে চাই', 'কৃষি কাজ'],
        post: ['শ্রমিক চাই', 'শ্রমিক দরকার', 'শ্রমিক খুঁজছি', 'কাজ দিতে চাই', 'কাজের বিজ্ঞাপন দিতে চাই'],
        cancel: ['বাতিল', 'বাতিল করো', 'বন্ধ করো', 'থামো'],
    };
    for (const [action, phrases] of Object.entries(commands)) {
        if (phrases.some(phrase => phrase.normalize() === words)) return action;
    }
    return null;
}

// Only the required F20 posting fields. Optional meals and transport stay on the original form.
const workTypes = {
    planting: 'রোপণ', harvesting: 'ফসল কাটা', weeding: 'আগাছা পরিষ্কার', irrigation: 'সেচ',
    fertilizer: 'সার প্রয়োগ', spraying: 'স্প্রে করা', other: 'অন্যান্য',
};
const wageBases = { daily: 'দৈনিক', task: 'পুরো কাজ', unit: 'প্রতি একক' };

const questions = [
    ['title', 'কাজের নাম', 'কাজের নাম কী? যেমন, আমন ধান কাটা।'],
    ['work_type', 'ধরন', 'কী ধরনের কাজ? যেমন, ফসল কাটা অথবা সেচ।', workTypes],
    ['description', 'বিবরণ', 'কী করতে হবে আর কতক্ষণ কাজ করতে হবে বলুন।'],
    ['location', 'স্থান', 'কাজ কোথায় হবে? গ্রাম ও উপজেলার নাম বলুন।'],
    ['work_date', 'তারিখ', 'কবে কাজ শুরু হবে? আজ, আগামীকাল বা পরশু বলুন। অন্য তারিখ ক্যালেন্ডারে বেছে নিন।'],
    ['required_workers', 'শ্রমিক', 'কতজন শ্রমিক লাগবে?'],
    ['wage_basis', 'মজুরির ধরন', 'মজুরি কীভাবে দেবেন? দৈনিক, পুরো কাজ নাকি প্রতি একক?', wageBases],
    ['unit_label', 'একক', 'কোন একক ধরে মজুরি দেবেন? যেমন, বস্তা বা বিঘা।'],
    ['proposed_wage', 'মজুরি', 'প্রতি শ্রমিককে কত টাকা দেবেন?'],
];

const smallNumbers = 'শূন্য এক দুই তিন চার পাঁচ ছয় সাত আট নয় দশ এগারো বারো তেরো চৌদ্দ পনেরো ষোলো সতেরো আঠারো উনিশ বিশ'.normalize().split(' ');

// Reject unclear amounts rather than extracting the first number from a sentence.
export function jobAnswer(name, transcript, today) {
    const text = transcript.normalize().trim().replace(/[।!?.,]+$/u, '').trim();
    if (!text) return null;
    if (name === 'work_type' || name === 'wage_basis') {
        const choices = name === 'work_type' ? workTypes : wageBases;
        const aliases = name === 'work_type'
            ? { 'ধান কাটা': 'harvesting', 'চারা রোপণ': 'planting', 'স্প্রে': 'spraying', 'সার দেওয়া': 'fertilizer' }
            : { 'প্রতিদিন': 'daily', 'দিন হিসেবে': 'daily', 'চুক্তি': 'task', 'একক': 'unit' };
        return Object.keys(choices).find(code => choices[code].normalize() === text)
            ?? Object.entries(aliases).find(([word]) => word.normalize() === text)?.[1] ?? null;
    }
    if (name === 'work_date') {
        const offset = ['আজ', 'আগামীকাল', 'পরশু'].indexOf(text === 'কাল' ? 'আগামীকাল' : text);
        if (offset === -1 || !today) return null;
        // The form's min comes from FarmJob::today() in Bangladesh, independent of device time.
        const day = new Date(today + 'T00:00:00Z');
        day.setUTCDate(day.getUTCDate() + offset);
        return day.toISOString().slice(0, 10);
    }
    if (name !== 'required_workers' && name !== 'proposed_wage') return transcript.trim() || null;

    const count = name === 'required_workers';
    const value = text.replace(/[০-৯]/gu, digit => '০১২৩৪৫৬৭৮৯'.indexOf(digit))
        .replace(count ? /\s*জন(?: শ্রমিক)?$/u : /\s*টাকা$/u, '').trim();
    const parts = smallNumbers.includes(value) ? null : value.match(/^(.+?)\s*(শো|শত|শ|হাজার)$/u);
    const base = parts ? parts[1] : value;
    const number = /^\d+(?:\.\d{1,2})?$/u.test(base) ? Number(base) : smallNumbers.indexOf(base);
    const amount = number * (!parts ? 1 : parts[2] === 'হাজার' ? 1000 : 100);
    if (amount < 1 || (count ? !Number.isInteger(amount) || amount > 1000 : amount > 99999999.99)) return null;
    return String(amount);
}

function hasEdits(form) {
    return Array.from(form.elements).some(field => {
        if (field.matches('select')) {
            const initial = Array.from(field.options).find(option => option.defaultSelected) || field.options[0];
            return field.value !== (initial?.value ?? '');
        }
        if (field.type === 'checkbox' || field.type === 'radio') return field.checked !== field.defaultChecked;
        return field.matches('input, textarea') && field.value !== field.defaultValue;
    });
}

// The browser owns permission prompts. Closing the assistant cannot dismiss one, so release even a late grant.
export async function requestMicrophone(devices, signal) {
    const stream = await devices.getUserMedia({ audio: true });
    if (!signal.aborted) return stream;
    for (const track of stream.getTracks()) track.stop();
    return null;
}

const SAMPLE_RATE = 16000;
const MAX_SECONDS = 10;

// Gemini can invent a sentence for a silent clip, so never send one.
// Speech needs at least 150 ms above the background level, counted in 50 ms pieces.
export function hasSpeech(samples, rate = SAMPLE_RATE) {
    const size = Math.round(rate / 20);
    let loud = 0;
    for (let start = 0; start + size <= samples.length; start += size) {
        let power = 0;
        for (let i = start; i < start + size; i++) power += samples[i] ** 2;
        if (Math.sqrt(power / size) > 0.01) loud++;
    }
    return loud >= 3;
}

// Decide from 50 ms loudness levels whether the speaker has finished, so nobody has to tap Done.
// The limit follows the loudest sound, because a field or a market is never fully quiet.
export function speechEnded(levels, quietMs) {
    const limit = Math.max(0.01, 0.15 * levels.reduce((a, b) => Math.max(a, b), 0));
    const last = levels.findLastIndex(level => level > limit);
    return levels.filter(level => level > limit).length >= 3 && (levels.length - 1 - last) * 50 >= quietMs;
}

// Chrome's own speech service answers fastest. iPhone browsers and Brave have it in name only.
export function hasFastSpeech(agent, isBrave) {
    return /Chrome\//.test(agent) && !isBrave;
}

// Browsers record different formats (WebM, MP4). 16-bit mono WAV is the one format we upload.
export function encodeWav(samples, rate = SAMPLE_RATE) {
    const view = new DataView(new ArrayBuffer(44 + samples.length * 2));
    const text = (at, value) => [...value].forEach((char, i) => view.setUint8(at + i, char.charCodeAt(0)));
    text(0, 'RIFF');
    view.setUint32(4, 36 + samples.length * 2, true);
    text(8, 'WAVEfmt ');
    view.setUint32(16, 16, true); // size of this header block
    view.setUint16(20, 1, true); // PCM, not compressed
    view.setUint16(22, 1, true); // mono
    view.setUint32(24, rate, true);
    view.setUint32(28, rate * 2, true); // bytes per second
    view.setUint16(32, 2, true); // bytes per sample
    view.setUint16(34, 16, true); // bits per sample
    text(36, 'data');
    view.setUint32(40, samples.length * 2, true);
    samples.forEach((sample, i) => view.setInt16(44 + i * 2, Math.max(-1, Math.min(1, sample)) * 32767, true));
    return view.buffer;
}

// Chrome listens, notices the end of the sentence and returns the words. Rejects when its service is unusable.
function browserSpeech(Recognition, signal, choose, started) {
    return new Promise((resolve, reject) => {
        const input = new Recognition();
        // Some browsers offer the service but never start it.
        const timer = setTimeout(() => {
            reject(new Error('no-start'));
            input.abort();
        }, 3000);
        signal.addEventListener('abort', () => input.abort());
        input.lang = 'bn-BD';
        input.maxAlternatives = 5;
        input.onaudiostart = () => clearTimeout(timer);
        input.onresult = event => resolve(choose(Array.from(event.results[0], guess => guess.transcript.trim())));
        input.onerror = event => {
            clearTimeout(timer);
            if (event.error === 'no-speech' || event.error === 'aborted') resolve('');
            else reject(new Error(event.error));
        };
        input.onend = () => {
            clearTimeout(timer);
            resolve('');
        };
        input.start();
        started(() => input.stop());
    });
}

// Resolves with the recording when the speaker finishes, on Done, at the time limit or on cancel.
// Always releases the microphone. Without a running meter, Done and the time limit still work.
function recordClip(stream, signal, meter, quietMs, started) {
    return new Promise((resolve, reject) => {
        const release = () => stream.getTracks().forEach(track => track.stop());
        try {
            const chunks = [];
            const recorder = new MediaRecorder(stream);
            const stop = () => recorder.state !== 'inactive' && recorder.stop();
            const timer = setTimeout(stop, MAX_SECONDS * 1000);
            const levels = [];
            const analyser = meter.createAnalyser();
            const wave = new Float32Array(analyser.fftSize);
            meter.createMediaStreamSource(stream).connect(analyser);
            const listener = setInterval(() => {
                analyser.getFloatTimeDomainData(wave);
                levels.push(Math.sqrt(wave.reduce((sum, value) => sum + value * value, 0) / wave.length));
                if (speechEnded(levels, quietMs)) stop();
            }, 50);
            signal.addEventListener('abort', stop);
            recorder.ondataavailable = event => chunks.push(event.data);
            recorder.onstop = () => {
                clearTimeout(timer);
                clearInterval(listener);
                release();
                resolve(new Blob(chunks, { type: recorder.mimeType }));
            };
            recorder.start();
            started(stop);
        } catch (error) {
            release();
            reject(error);
        }
    });
}

async function toSamples(clip) {
    // Decoding in a 16 kHz context also converts the recording to 16 kHz.
    const audio = await new OfflineAudioContext(1, 1, SAMPLE_RATE).decodeAudioData(await clip.arrayBuffer());
    return audio.getChannelData(0).slice(0, SAMPLE_RATE * MAX_SECONDS);
}

export function permissionHelp(agent, touchPoints = 0) {
    if (/iPhone|iPad|iPod/.test(agent) || (/Macintosh/.test(agent) && touchPoints > 1)) return 'iphone_mic';
    if (/Windows/.test(agent)) return 'windows_mic';
    if (/Macintosh/.test(agent)) return /Chrome|Chromium|Edg/.test(agent) ? 'chrome_mac_mic' : 'safari_mac_mic';
    return 'site_mic';
}

function setupVoice(panel) {
    const form = document.querySelector('[data-market-filters]');
    const item = form?.elements.namedItem('item');
    const group = form?.elements.namedItem('group');
    const products = JSON.parse(panel.dataset.products);
    const dialog = panel.querySelector('dialog');
    const example = panel.querySelector('[data-example]');
    const results = panel.querySelector('[data-results]');
    const link = panel.querySelector('[data-link]');
    const shortcuts = panel.querySelector('[data-shortcuts]');
    const heard = panel.querySelector('[data-heard]');
    const destinations = new Map(Array.from(shortcuts.querySelectorAll('[data-action]'),
        anchor => [anchor.dataset.action, anchor]));
    let readings = JSON.parse(panel.dataset.readings);
    const messages = JSON.parse(panel.dataset.messages);
    const listen = panel.querySelector('[data-listen]');
    const prompt = panel.querySelector('[data-prompt]');
    const prices = panel.querySelector('[data-prices]');
    const stop = panel.querySelector('[data-stop]');
    const status = panel.querySelector('[role="status"]');
    const support = panel.querySelector('[data-support]');
    const commandBox = panel.querySelector('[data-command]');
    const command = commandBox.querySelector('input');
    const done = panel.querySelector('[data-done]');
    const synth = window.speechSynthesis;
    let voice;
    let active = null;
    const platform = permissionHelp(navigator.userAgent, navigator.maxTouchPoints);
    const help = messages[platform];
    if (platform === 'windows_mic') {
        commandBox.querySelector('#voice-keyboard-hint').append(' ' + messages.windows_keyboard);
    }
    const canRecord = window.isSecureContext && !!navigator.mediaDevices?.getUserMedia
        && !!window.MediaRecorder && !!window.OfflineAudioContext;
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    let fastSpeech = !!Recognition && hasFastSpeech(navigator.userAgent, !!navigator.brave);

    // All answers stay inside the dialog until the farmer accepts the read-back.
    const guide = panel.querySelector('[data-guide]');
    const job = guide && Array.from(document.forms).find(form =>
        form.method === 'post' && form.action === panel.dataset.jobForm);
    let draft = null;
    let step = 0;
    let spokenPrompt = [];
    let editor;
    let correcting = false;

    function steps() {
        return questions.filter(([key]) => key !== 'unit_label' || draft.wage_basis === 'unit');
    }

    function beginJob() {
        cancel();
        results.replaceChildren();
        heard.textContent = '';
        readings = [];
        draft = Object.fromEntries(questions.map(([key]) => [key, job.elements.namedItem(key).value]));
        correcting = false;
        guide.hidden = false;
        if (!dialog.open) dialog.showModal();
        showStep(0);
    }

    function showStep(index) {
        cancel();
        step = index;
        const fields = steps();
        const current = fields[index];
        const answer = guide.querySelector('[data-answer]');
        const review = guide.querySelector('[data-review]');
        const label = guide.querySelector('[data-question]');
        const progress = guide.querySelector('[data-progress]');
        answer.replaceChildren();
        review.replaceChildren();
        review.hidden = !!current;
        guide.querySelector('[data-next]').hidden = !current;
        guide.querySelector('[data-back]').hidden = index === 0;
        guide.querySelector('[data-apply]').hidden = !!current;
        heard.textContent = '';
        editor = null;
        if (current) {
            const [key, , question] = current;
            label.textContent = question;
            progress.textContent = 'প্রশ্ন ' + (step + 1) + ' / ' + fields.length;
            // Reuse the original input type, date bounds, select values and validation.
            editor = job.elements.namedItem(key).cloneNode(true);
            editor.id = 'voice-answer';
            editor.setAttribute('aria-labelledby', 'voice-question-label');
            editor.removeAttribute('name');
            editor.removeAttribute('aria-describedby');
            editor.removeAttribute('aria-invalid');
            editor.removeAttribute('data-select-search');
            editor.required = true;
            editor.value = draft[key];
            if (editor.tagName === 'TEXTAREA') editor.rows = 3;
            answer.append(editor);
            spokenPrompt = [question];
        } else {
            progress.textContent = 'তথ্য যাচাই';
            label.textContent = 'সংশোধন করতে নিচের তথ্য চাপুন। নিশ্চিত করলে ফর্ম পূরণ হবে। প্রকাশ করতে আলাদা বোতাম চাপতে হবে।';
            spokenPrompt = [];
            fields.forEach(([key, title, , choices], i) => {
                let value = choices ? choices[draft[key]] : draft[key];
                if (key === 'work_date') {
                    value = new Intl.DateTimeFormat('bn-BD', {dateStyle: 'long', timeZone: 'UTC'}).format(new Date(value));
                }
                if (key === 'proposed_wage') value += ' টাকা';
                const row = document.createElement('button');
                row.type = 'button';
                row.textContent = title + ' — ' + value;
                row.addEventListener('click', () => {
                    correcting = true;
                    showStep(i);
                });
                review.append(row);
                spokenPrompt.push(title + '। ' + value + '।');
            });
            spokenPrompt.push(label.textContent);
        }
        finish();
        dialog.scrollTop = 0;
        if (voice) speak(spokenPrompt);
    }

    function nextAnswer() {
        cancel();
        const key = steps()[step][0];
        if (!editor.value.trim() || (editor.maxLength > 0 && editor.value.length > editor.maxLength) || !editor.reportValidity()) return finish(messages.answer_error);
        draft[key] = editor.value.trim();
        // A correction returns straight to review unless it introduces a new required unit.
        const fields = steps();
        const missing = fields.findIndex(([name]) => !draft[name]);
        const next = correcting ? (missing === -1 ? fields.length : missing) : step + 1;
        showStep(next);
    }

    function acceptSpeech(text) {
        const key = steps()[step][0];
        const value = jobAnswer(key, text, job.elements.namedItem('work_date').min);
        if (!value) return finish(messages.answer_error);
        editor.value = value;
        nextAnswer();
    }

    if (job) {
        guide.querySelector('[data-next]').addEventListener('click', nextAnswer);
        guide.querySelector('[data-back]').addEventListener('click', () => {
            correcting = false;
            showStep(step - 1);
        });
        guide.querySelector('[data-apply]').addEventListener('click', () => {
            if (!draft || editor) return;
            cancel();
            for (const [key] of steps()) {
                const field = job.elements.namedItem(key);
                field.value = draft[key];
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
            dialog.close();
            // Only the original Publish job button submits to F20.
            job.querySelector('button[type=submit]').focus();
        });
        destinations.get('post').addEventListener('click', event => {
            event.preventDefault();
            beginJob();
        });
    }

    function refresh() {
        const voices = synth?.getVoices() || [];
        voice = voices.find(v => /^bn[-_]BD$/i.test(v.lang)) || voices.find(v => /^bn([-_]|$)/i.test(v.lang));
        const listening = !!active?.stopRecording;
        dialog.toggleAttribute('data-listening', listening);
        panel.querySelector('.voice-symbol').hidden = !listening;
        listen.hidden = !canRecord || !!active || (!!draft && !editor);
        done.hidden = !listening;
        commandBox.hidden = !!active || !!draft;
        prompt.hidden = !!active || !!results.childElementCount;
        prices.hidden = !!active || !readings.length;
        example.hidden = !!draft || !!results.childElementCount;
        shortcuts.hidden = example.hidden;
        link.hidden = !results.childElementCount;
        heard.hidden = !heard.textContent;
        prompt.disabled = !voice || !!active;
        prices.disabled = prompt.disabled || !readings.length;
        stop.hidden = !active || listening;
        const unsupported = !window.isSecureContext ? messages.https : !canRecord && messages.unavailable;
        support.textContent = [unsupported, !voice && messages.no_voice].filter(Boolean).join(' ');
        support.hidden = !support.textContent;
    }

    function finish(message = '') {
        active = null;
        status.textContent = message;
        refresh();
    }

    function cancel() {
        const current = active;
        if (!current) return;
        finish();
        if (current.abort) current.abort();
        else synth.cancel();
    }

    function handleCommand(text) {
        const action = voiceCommand(text);
        heard.textContent = text;
        if (action === 'cancel') {
            cancel();
            dialog.close();
            return;
        }
        if (draft) return acceptSpeech(text);
        if (action === 'post' && job) return beginJob();
        if (!action) return findPrices(text);

        const destination = destinations.get(action);
        if (!destination) return finish(messages.farmer_only);
        finish();
        // Don't navigate away from an unfinished form on a speech recognition mistake.
        if (Array.from(document.forms).some(hasEdits)) {
            status.textContent = messages.leave;
            destination.focus();
            return;
        }
        window.location.assign(destination.href);
    }

    function findPrices(text) {
        const { match, options } = matchProduct(text, products);
        readings = [];
        if (match) return showPrices(match);
        if (!options.length) return finish(messages.retry);

        // "চালের দাম" could mean three products, so ask instead of guessing.
        const question = document.createElement('p');
        question.textContent = 'কোনটির দাম জানতে চান?';
        results.append(question);
        for (const code of options) {
            const choice = document.createElement('button');
            choice.type = 'button';
            choice.textContent = products[code].name;
            choice.addEventListener('click', () => {
                cancel();
                results.replaceChildren();
                showPrices(code);
            });
            results.append(choice);
        }
        finish();
        if (voice) speak([question.textContent, ...options.map(code => products[code].name)]);
    }

    async function showPrices(code) {
        // Only the selected filters leave the page. A spoken search never submits a form.
        readings = [];
        const url = new URL(panel.dataset.search);
        url.searchParams.set('item', code);
        if (form) {
            item.value = code;
            if (group) group.disabled = group.value !== products[code].group;
            for (const key of ['market', 'type']) {
                const value = form.elements.namedItem(key).value;
                if (value) url.searchParams.set(key, value);
            }
        }
        link.href = url;
        const request = new AbortController();
        active = request;
        status.textContent = messages.loading;
        refresh();
        try {
            const response = await fetch(url, { signal: request.signal });
            if (!response.ok) throw new Error();
            // Read the same F11 page a manual search would show, without running its scripts.
            const template = document.createElement('template');
            template.innerHTML = await response.text();
            if (active !== request || !dialog.open) return;
            const board = template.content.querySelector('[data-price-voice]');
            readings = JSON.parse(board.dataset.readings);
            if (!readings.length) readings = [products[code].name + '। আজকের কোনো দাম পাওয়া যায়নি।'];
            for (const line of readings) {
                const row = document.createElement('p');
                row.textContent = line;
                results.append(row);
            }
            finish();
            if (voice) speak(readings);
        } catch {
            if (active === request) finish(messages.lookup_failed);
        }
    }

    form?.addEventListener('change', event => {
        cancel();
        if (event.target === item && group) group.disabled = false;
        readings = [];
        results.replaceChildren();
        link.href = panel.dataset.search;
        finish();
    });

    function resetCommand() {
        heard.textContent = '';
        results.replaceChildren();
        link.href = panel.dataset.search;
    }

    // One tap: ask for the microphone, then listen until the speaker stops.
    // Chrome writes down the words itself. Everywhere else, or if that fails, Laravel and Gemini do it.
    // Every step checks that this attempt is still the active one, because Close or Stop may come first.
    async function startListening() {
        if (active) return;
        resetCommand();
        if (!canRecord) return finish(window.isSecureContext ? messages.unavailable : messages.https);
        const attempt = new AbortController();
        active = attempt;
        status.textContent = messages.permission;
        refresh();
        const listening = message => stopRecording => {
            attempt.stopRecording = stopRecording;
            status.textContent = message;
            refresh();
        };
        // Safari only lets a sound meter run when it is created directly in the tap.
        const meter = new AudioContext();

        try {
            let stream = await requestMicrophone(navigator.mediaDevices, attempt.signal);
            if (!stream) return;
            let text = null;
            let invitation = messages.listening;
            if (fastSpeech) {
                stream.getTracks().forEach(track => track.stop());
                const choose = guesses => draft ? guesses[0] : bestGuess(guesses, products);
                try {
                    text = await browserSpeech(Recognition, attempt.signal, choose, listening(invitation));
                } catch {
                    fastSpeech = false; // do not try it again on this page
                    invitation = messages.repeat;
                    if (active !== attempt) return;
                    stream = await requestMicrophone(navigator.mediaDevices, attempt.signal);
                    if (!stream) return;
                }
            }
            if (text === null) {
                // People pause while describing a job. Other answers are only a few words.
                const quietMs = draft && steps()[step][0] === 'description' ? 2000 : 900;
                const clip = await recordClip(stream, attempt.signal, meter, quietMs, listening(invitation));
                if (active !== attempt) return;
                text = await writeDown(clip, attempt);
            }
            if (active !== attempt || !dialog.open) return;
            if (!text) return finish(messages.silent);
            finish();
            handleCommand(text);
        } catch (error) {
            if (active !== attempt) return;
            if (['NotAllowedError', 'SecurityError'].includes(error.name)) {
                return finish(messages.denied + ' ' + help);
            }
            finish(error.name === 'NotFoundError' ? messages.no_mic : (messages[error.message] || messages.busy));
        } finally {
            meter.close();
        }
    }

    async function writeDown(clip, attempt) {
        attempt.stopRecording = null;
        status.textContent = messages.transcribing;
        refresh();
        try {
            const samples = await toSamples(clip);
            return hasSpeech(samples) && active === attempt ? await transcribe(samples, attempt.signal) : '';
        } catch (error) {
            throw new Error(error.message === '429' ? 'too_many' : 'speech_failed');
        }
    }

    async function transcribe(samples, signal) {
        const body = new FormData();
        body.append('audio', new Blob([encodeWav(samples)], { type: 'audio/wav' }), 'voice.wav');
        // Tell the server which question is being answered, so it expects the right words.
        if (draft) body.append('field', steps()[step][0]);
        const response = await fetch(panel.dataset.transcribe, {
            method: 'POST', body, signal,
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': panel.dataset.csrf },
        });
        if (!response.ok) throw new Error(String(response.status));
        return (await response.json()).text;
    }

    function sendCommand() {
        const text = command.value.trim();
        if (active || draft || !text || !dialog.open) return;
        resetCommand();
        command.value = '';
        handleCommand(text);
    }

    commandBox.querySelector('button').addEventListener('click', sendCommand);
    command.addEventListener('keydown', event => {
        if (event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            sendCommand();
        }
    });

    shortcuts.addEventListener('click', cancel);
    panel.querySelector('[data-launch]').addEventListener('click', () => {
        dialog.showModal();
        startListening();
    });
    panel.querySelector('[data-close]').addEventListener('click', () => {
        cancel();
        dialog.close();
    });
    dialog.addEventListener('close', () => {
        cancel();
        command.value = '';
        if (draft) {
            draft = null;
            spokenPrompt = [];
            guide.hidden = true;
            guide.querySelector('[data-answer]').replaceChildren();
            guide.querySelector('[data-review]').replaceChildren();
            editor = null;
            finish();
        }
    });
    dialog.addEventListener('cancel', cancel);
    listen.addEventListener('click', startListening);
    done.addEventListener('click', () => active?.stopRecording?.());

    // Speak one observation at a time so long pages can be stopped between rows.
    function speak(lines, index = 0) {
        try {
            const line = new SpeechSynthesisUtterance(lines[index]);
            line.voice = voice;
            line.lang = voice.lang;
            line.onend = () => {
                if (active !== line) return;
                if (index + 1 < lines.length) speak(lines, index + 1);
                else finish();
            };
            line.onerror = () => {
                if (active === line) finish(messages.failed);
            };
            active = line;
            status.textContent = messages.speaking;
            refresh();
            synth.speak(line);
        } catch {
            finish(messages.failed);
        }
    }

    prompt.addEventListener('click', () => {
        const options = Array.from(destinations.values(), anchor => anchor.textContent.trim());
        speak(draft ? spokenPrompt : [example.textContent, options.join('। ')]);
    });
    prices.addEventListener('click', () => speak(readings));
    stop.addEventListener('click', cancel);
    window.addEventListener('pagehide', cancel);
    synth?.addEventListener('voiceschanged', refresh);
    refresh();
    panel.hidden = false;
    if (job && location.hash === '#voice-job') {
        history.replaceState(history.state, '', location.pathname + location.search);
        beginJob();
    }
}

if (typeof document !== 'undefined') {
    const panel = document.querySelector('[data-price-voice]');
    if (panel) setupVoice(panel);
}
