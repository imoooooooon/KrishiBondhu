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
    const form = document.querySelector('[data-market-filters]');
    const item = form?.elements.namedItem('item');
    const group = form?.elements.namedItem('group');
    const products = JSON.parse(panel.dataset.products);
    const dialog = panel.querySelector('dialog');
    const example = panel.querySelector('[data-example]');
    const results = panel.querySelector('[data-results]');
    const link = panel.querySelector('[data-link]');
    let readings = JSON.parse(panel.dataset.readings);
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

    function refresh() {
        const voices = synth?.getVoices() || [];
        voice = voices.find(v => /^bn[-_]BD$/i.test(v.lang)) || voices.find(v => /^bn([-_]|$)/i.test(v.lang));
        dialog.toggleAttribute('data-listening', !!active && active.lang === 'bn-BD' && !!active.abort);
        listen.hidden = !Recognition || !!active;
        prompt.hidden = prices.hidden = !!active;
        example.hidden = !!results.childElementCount;
        prompt.disabled = !voice || !!active;
        prices.disabled = prompt.disabled || !readings.length;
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

    async function findPrices(text) {
        const code = matchProduct(text, products);
        const heard = '“' + text + '”';
        if (!code) {
            readings = [];
            return finish(heard + ' ' + messages.retry);
        }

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
            finish(heard);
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

    function startListening() {
        if (!Recognition) return;
        results.replaceChildren();
        link.href = panel.dataset.search;
        try {
            const input = new Recognition();
            input.lang = 'bn-BD';
            input.onresult = event => {
                if (active === input) findPrices(event.results[0][0].transcript.trim());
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
    }

    panel.querySelector('[data-launch]').addEventListener('click', () => {
        dialog.showModal();
        startListening();
    });
    panel.querySelector('[data-close]').addEventListener('click', () => {
        cancel();
        dialog.close();
    });
    dialog.addEventListener('close', cancel);
    dialog.addEventListener('cancel', cancel);
    listen.addEventListener('click', startListening);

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
    prices.addEventListener('click', () => speak(readings));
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
