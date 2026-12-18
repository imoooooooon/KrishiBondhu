// Match whole product names, including the possessive in "আলুর দাম কত?".
// Leave the form untouched when the speaker names more than one product.
export function matchProduct(transcript, products) {
    let words = ' ' + transcript.normalize().replace(/[\p{P}\s]+/gu, ' ').trim() + ' ';
    const phrases = [];
    for (const [code, { name }] of Object.entries(products)) {
        // Turn labels like "চাল (মোটা)" and "ইলিশ (মাছ)" into spoken phrases.
        const [base, qualifier] = name.normalize().split(/ \(|\)/u);
        const names = qualifier ? [base + ' ' + qualifier, qualifier + ' ' + base] : [base];
        if (qualifier === 'মাছ') names.push(base);
        for (const phrase of names) phrases.push({ code, phrase });
    }

    // Consume "হাঁসের ডিম" before testing "হাঁস" on its own.
    phrases.sort((a, b) => b.phrase.length - a.phrase.length);
    let match = null;
    for (const { code, phrase } of phrases) {
        for (const suffix of ['', 'র', 'ের']) {
            const token = ' ' + phrase + suffix + ' ';
            if (!words.includes(token)) continue;
            if (match && match !== code) return null;
            match = code;
            words = words.replaceAll(token, ' ');
        }
    }
    return match;
}

function setupVoice(panel) {
    const form = panel.closest('form');
    const item = form.elements.namedItem('item');
    const group = form.elements.namedItem('group');
    const products = JSON.parse(panel.dataset.products);
    const readings = JSON.parse(panel.dataset.readings);
    const messages = JSON.parse(panel.dataset.messages);
    const listen = panel.querySelector('[data-listen]');
    const prompt = panel.querySelector('[data-prompt]');
    const prices = panel.querySelector('[data-prices]');
    const stop = panel.querySelector('[data-stop]');
    const status = panel.querySelector('[role="status"]');
    const support = panel.querySelector('[data-support]');
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const synth = window.speechSynthesis;
    let voice;
    let active = null;

    // A pending search must never read the previous result set as its own.
    const filters = Array.from(form.querySelectorAll('select'));
    function filtersChanged() {
        return filters.some(select => !select.selectedOptions[0]?.defaultSelected);
    }

    function refresh() {
        const voices = synth?.getVoices() || [];
        voice = voices.find(v => /^bn[-_]BD$/i.test(v.lang)) || voices.find(v => /^bn([-_]|$)/i.test(v.lang));
        listen.disabled = !Recognition || !!active;
        prompt.disabled = !voice || !!active;
        prices.disabled = prompt.disabled || filtersChanged();
        stop.hidden = !active;
        support.textContent = [!Recognition && messages.unavailable, !voice && messages.no_voice].filter(Boolean).join(' ');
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

    function selectProduct(text) {
        const code = matchProduct(text, products);
        const heard = '“' + text + '” ';
        if (!code) return finish(heard + messages.retry);
        item.value = code;
        if (group) group.disabled = group.value !== products[code].group;
        finish(heard + messages.review + (group?.disabled ? ' ' + messages.group : ''));
    }

    form.addEventListener('change', event => {
        cancel();
        if (event.target === item && group) group.disabled = false;
        refresh();
        status.textContent = '';
    });

    listen.addEventListener('click', () => {
        try {
            const input = new Recognition();
            input.lang = 'bn-BD';
            input.onresult = event => {
                if (active === input) selectProduct(event.results[0][0].transcript.trim());
            };
            input.onerror = event => {
                if (active !== input) return;
                const denied = ['not-allowed', 'service-not-allowed'].includes(event.error);
                finish(denied ? messages.denied : event.error === 'no-speech' ? messages.retry : messages.unavailable);
            };
            input.onend = () => {
                if (active === input) finish(messages.retry);
            };
            active = input;
            status.textContent = messages.listening;
            refresh();
            input.start();
        } catch {
            finish(messages.unavailable);
        }
    });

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

    prompt.addEventListener('click', () => speak([panel.querySelector('[data-example]').textContent]));
    prices.addEventListener('click', () => speak(readings.length ? readings : ['এই পাতায় আজকের কোনো দাম নেই।']));
    stop.addEventListener('click', cancel);
    window.addEventListener('pagehide', cancel);
    synth?.addEventListener('voiceschanged', refresh);
    refresh();
    panel.hidden = false;
}

if (typeof document !== 'undefined') {
    const panel = document.querySelector('[data-price-voice]');
    if (panel) setupVoice(panel);
}
