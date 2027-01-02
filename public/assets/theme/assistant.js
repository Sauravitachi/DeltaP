const VoiceAssistant = (() => {
    const $ = (id) => document.getElementById(id);
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    const STATES = {
        idle: 'Tap the circle or press space to talk',
        listening: 'Listening',
        thinking: 'Working on it',
        speaking: 'Speaking',
    };
    const STOP = /^(bas|bus|stop|band karo|ruko|बस|बंद करो|रुको)[\s.।!]*$/i;

    let config;
    let root;
    let settings;
    let state = 'idle';
    let recognition = null; // listening for a command
    let wake = null; // listening for the wake word
    let wakeBlocked = false;
    let conversation = false;
    let fresh = true;
    let request = null;
    let audio = null;
    let turn = 0; // anything started in an earlier turn is ignored
    let opener = null;

    const isOpen = () => !root.hidden;
    const storeKey = () => `assistant:${config.userId}`;
    const save = () => { try { localStorage.setItem(storeKey(), JSON.stringify(settings)); } catch { /* private mode */ } };

    const setState = (next, text) => {
        state = next;
        root.dataset.state = next;
        $('va-state').textContent = text ?? STATES[next];
        $('va-conversation').hidden = !conversation;
    };
    const show = (text) => { $('va-line').textContent = text; };

    const log = (text, who) => {
        const list = $('va-log');
        list.querySelector('.va-dim')?.remove();
        const line = document.createElement('p');
        line.className = `is-${who}`;
        line.textContent = text;
        list.append(line);
        while (list.children.length > 30) list.firstChild.remove();
        list.scrollTop = list.scrollHeight;
    };

    const showPanels = (panels) => {
        $('va-panels').replaceChildren(...panels.map((panel) => {
            const box = document.createElement('section');
            box.className = 'va-panel';
            const title = document.createElement('h2');
            const link = document.createElement('a');
            title.textContent = panel.title;
            link.href = panel.url;
            link.textContent = 'Open';
            title.append(link);
            const list = document.createElement('ul');
            for (const row of panel.rows) {
                const item = document.createElement('li');
                const name = document.createElement('b');
                const text = document.createElement('span');
                name.textContent = row.name;
                text.textContent = row.text;
                if (row.tone) text.className = `is-${row.tone}`;
                item.append(name, text);
                list.append(item);
            }
            if (!panel.rows.length) list.textContent = 'Nothing to show.';
            box.append(title, list);
            return box;
        }));
    };

    // Changes that happen only after a yes, by voice or button
    const showWaiting = (changes) => {
        const box = document.createElement('form');
        box.className = 'va-panel va-waiting';
        box.addEventListener('submit', (event) => { event.preventDefault(); ask('yes'); });
        const title = document.createElement('h2');
        title.textContent = 'Shall I do this?';
        box.append(title);
        for (const [index, change] of changes.entries()) {
            const name = document.createElement('b');
            name.textContent = change.title;
            const list = document.createElement('ul');
            for (const [key, value] of Object.entries(change.details)) {
                const item = document.createElement('li');
                const label = document.createElement('span');
                label.textContent = `${key}: `;
                item.append(label, value === '' ? '(empty)' : value);
                list.append(item);
            }
            box.append(name, list);
            // Typed here so that it never reaches the AI
            for (const field of change.secrets) {
                const label = document.createElement('label');
                const input = document.createElement('input');
                label.textContent = field.replaceAll('_', ' ');
                input.type = 'password';
                input.required = true;
                input.autocomplete = 'new-password';
                input.name = field;
                input.dataset.change = index;
                label.append(input);
                box.append(label);
            }
        }
        const buttons = document.createElement('div');
        for (const label of ['Yes, do it', 'No']) {
            const button = document.createElement('button');
            button.type = label === 'No' ? 'button' : 'submit';
            button.textContent = label;
            if (label === 'No') button.addEventListener('click', () => ask('no'));
            buttons.append(button);
        }
        box.append(buttons);
        $('va-panels').prepend(box);
    };

    // Stops listening, asking and speaking
    const halt = () => {
        turn++;
        recognition?.abort();
        recognition = null;
        request?.abort();
        request = null;
        audio?.pause();
        audio = null;
        window.speechSynthesis?.cancel();
    };

    const rest = (text) => {
        conversation = false;
        setState('idle', text);
    };

    const listen = () => {
        if (!Recognition) {
            rest('This browser cannot listen. Use Chrome or Edge, or type below.');
            return;
        }
        halt();
        stopWake();
        const mine = turn;
        let heard = '';
        let problem = null;
        conversation = true;

        recognition = new Recognition();
        recognition.lang = settings.language === 'hi' ? 'hi-IN' : 'en-IN';
        recognition.interimResults = true;
        recognition.onresult = (event) => {
            if (mine !== turn) return;
            heard = [...event.results].map((result) => result[0].transcript).join(' ').trim();
            show(`"${heard}"`);
        };
        recognition.onerror = (event) => { problem = event.error; };
        recognition.onend = () => {
            if (mine !== turn) return;
            recognition = null;
            if (heard) {
                if (STOP.test(heard)) { show(''); rest(); } else ask(heard);
            } else {
                rest({
                    'not-allowed': 'Allow the microphone in your browser to talk, or type below.',
                    'audio-capture': 'No microphone was found. You can type below.',
                    network: 'Speech recognition needs the internet. You can type below.',
                }[problem]);
            }
        };
        try {
            recognition.start();
            setState('listening');
        } catch {
            rest();
        }
    };

    const ask = async (text) => {
        halt();
        const mine = turn;
        log(text, 'user');
        show(`"${text}"`);
        setState('thinking');
        const secrets = {};
        root.querySelectorAll('.va-waiting input').forEach((input) => { (secrets[input.dataset.change] ??= {})[input.name] = input.value; });
        $('va-panels').querySelector('.va-waiting')?.remove();
        request = new AbortController();

        let answer;
        try {
            const response = await fetch(config.askUrl, {
                method: 'POST',
                signal: request.signal,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': $('csrf').content },
                body: JSON.stringify({ text, language: settings.language, fresh, secrets }),
            });
            if (!response.ok) throw new Error(response.status);
            answer = await response.json();
        } catch (error) {
            if (mine !== turn) return;
            show({
                401: 'You are signed out. Reload the page and sign in.',
                419: 'This page is too old. Reload it and try again.',
                429: 'Too many requests. Wait a minute and try again.',
            }[error.message] ?? 'I could not answer. Check the connection and try again.');
            rest();
            return;
        }
        if (mine !== turn) return;

        fresh = false;
        changed ||= answer.changed;
        log(answer.reply, 'assistant');
        show(answer.reply);
        showPanels(answer.panels);
        if (answer.waiting.length) showWaiting(answer.waiting);
        if (!settings.muted) {
            setState('speaking');
            await speak(answer.reply, mine);
            if (mine !== turn) return;
        }
        if (answer.url) {
            location.href = answer.url;
            return;
        }
        // While a password is typed, sounds in the room must not answer
        const typing = root.querySelector('.va-waiting input');
        conversation && !typing ? listen() : rest();
        typing?.focus();
    };
    let changed = false;

    const speak = async (text, mine) => {
        if (config.speakUrl && settings.engine === 'openai') {
            try {
                const response = await fetch(config.speakUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': $('csrf').content, Accept: 'application/json' },
                    body: JSON.stringify({ text: text.slice(0, 1000), voice: settings.voice }),
                });
                if (!response.ok) throw new Error(response.status);
                const url = URL.createObjectURL(await response.blob());
                if (mine !== turn) return;
                await new Promise((resolve, reject) => {
                    audio = new Audio(url);
                    audio.onended = audio.onpause = resolve;
                    audio.onerror = reject;
                    audio.play().catch(reject);
                });
                URL.revokeObjectURL(url);
                return;
            } catch {
                if (mine !== turn) return; // otherwise use the browser's voice
            }
        }
        await browserSpeak(text, mine);
    };

    const browserSpeak = async (text, mine) => {
        if (!window.speechSynthesis) return;
        const lang = settings.language === 'en' && !/[\u0900-\u097F]/.test(text) ? 'en-IN' : 'hi-IN';
        const voices = speechSynthesis.getVoices();
        const voice = voices.find((v) => v.lang.replace('_', '-') === lang) ?? voices.find((v) => v.lang.startsWith(lang.slice(0, 2)));

        // Chrome cuts off long speech, so it is spoken one sentence at a time
        for (const sentence of text.match(/[^.।!?]+(?:[.।!?]+(?=\s|$)|[.।!?](?=\S)[^.।!?]*)*/g) ?? [text]) {
            if (mine !== turn) return;
            await new Promise((resolve) => {
                const speech = new SpeechSynthesisUtterance(sentence.trim());
                // Some computers have no voice and never say so
                const timer = setTimeout(resolve, 4000 + sentence.length * 150);
                speech.lang = lang;
                if (voice) speech.voice = voice;
                speech.onend = speech.onerror = () => { clearTimeout(timer); resolve(); };
                speechSynthesis.speak(speech);
            });
        }
    };

    // Wake word: listens in the background while the assistant is closed and this tab is in front
    const stopWake = () => {
        const old = wake;
        wake = null;
        old?.abort();
    };
    const startWake = () => {
        if (!Recognition || !settings.wake || wakeBlocked || wake || isOpen() || document.hidden) return;
        const mine = wake = new Recognition();
        mine.lang = 'en-IN';
        mine.continuous = true;
        mine.interimResults = true;
        mine.onresult = (event) => {
            if (wake !== mine) return;
            const said = [...event.results].slice(event.resultIndex).map((result) => result[0].transcript).join(' ').toLowerCase();
            if (said.split(/[^\p{L}\p{N}]+/u).includes(config.wakeWord.toLowerCase())) open(true);
        };
        mine.onerror = (event) => { if (['not-allowed', 'audio-capture'].includes(event.error)) wakeBlocked = true; };
        mine.onend = () => {
            if (wake !== mine) return;
            wake = null;
            setTimeout(startWake, 1000);
        };
        try { mine.start(); } catch { wake = null; }
    };

    const open = (talk = false) => {
        if (isOpen()) return;
        stopWake();
        opener = document.activeElement;
        root.hidden = false;
        document.querySelector('.page').inert = true;
        document.body.style.overflow = 'hidden';
        fresh = true;
        const hour = new Date().getHours();
        show(`Good ${hour < 12 ? 'morning' : hour < 17 ? 'afternoon' : 'evening'}, ${config.name}. What do you need?`);
        rest();
        $('va-orb').focus({ preventScroll: true });

        const today = new Date().toDateString();
        if (settings.briefing && settings.briefedOn !== today) {
            settings.briefedOn = today;
            save();
            ask('Brief me');
        } else if (talk) {
            listen();
        }
    };

    const close = () => {
        halt();
        rest();
        root.hidden = true;
        toggleSettings(false);
        document.querySelector('.page').inert = false;
        document.body.style.overflow = '';
        opener?.focus?.({ preventScroll: true });
        // The page behind may show what was just changed
        if (changed && document.querySelector('[data-shows-work]')) location.reload();
        changed = false;
        startWake();
    };

    const toggleSettings = (on) => {
        $('va-settings').hidden = !on;
        $('va-settings-btn').setAttribute('aria-expanded', on);
    };

    const paint = () => {
        root.querySelectorAll('[data-setting]').forEach((el) => {
            const value = settings[el.dataset.setting];
            if (el.type === 'checkbox') el.checked = value;
            else el.querySelectorAll('button').forEach((button) => {
                button.classList.toggle('is-on', button.value === value);
                button.setAttribute('aria-pressed', button.value === value);
            });
        });
        $('va-mute').setAttribute('aria-pressed', settings.muted);
        $('va-mute').firstElementChild.className = `ti ti-volume${settings.muted ? '-off' : ''}`;
    };

    const talk = () => {
        if (state === 'listening') recognition?.stop();
        else listen();
    };

    return {
        init(options) {
            config = options;
            root = $('va');
            settings = { language: 'hinglish', engine: config.speakUrl ? 'openai' : 'browser', voice: 'coral', wake: false, briefing: false, muted: false };
            try { Object.assign(settings, JSON.parse(localStorage.getItem(storeKey()) || '{}')); } catch { /* keep the defaults */ }
            paint();

            const clock = () => { $('va-clock').textContent = `${new Date().toLocaleTimeString('en-IN', { timeZone: 'Asia/Kolkata', hour: '2-digit', minute: '2-digit' })} IST`; };
            clock();
            setInterval(clock, 10000);

            $('va-launch').addEventListener('click', () => open());
            $('va-close').addEventListener('click', close);
            $('va-orb').addEventListener('click', talk);
            $('va-mic').addEventListener('click', talk);
            $('va-settings-btn').addEventListener('click', () => toggleSettings($('va-settings').hidden));
            $('va-mute').addEventListener('click', () => {
                settings.muted = !settings.muted;
                save();
                paint();
                if (settings.muted && state === 'speaking') { halt(); rest(); }
            });
            $('va-chips').addEventListener('click', (event) => {
                const chip = event.target.closest('button');
                if (chip) { conversation = false; ask(chip.textContent); }
            });
            $('va-form').addEventListener('submit', (event) => {
                event.preventDefault();
                const text = $('va-input').value.trim();
                if (!text) return;
                $('va-input').value = '';
                conversation = false;
                ask(text);
            });

            $('va-settings').addEventListener('click', (event) => {
                const button = event.target.closest('button');
                if (!button) return;
                settings[button.parentElement.dataset.setting] = button.value;
                save();
                paint();
                if (button.parentElement.dataset.setting === 'voice') {
                    halt();
                    settings.engine = 'openai';
                    save();
                    paint();
                    rest();
                    speak('Namaste, main aapki kya madad kar sakti hoon?', turn);
                }
            });
            $('va-settings').addEventListener('change', (event) => {
                settings[event.target.dataset.setting] = event.target.checked;
                wakeBlocked = false;
                save();
            });

            document.addEventListener('keydown', (event) => {
                if (event.ctrlKey && !event.shiftKey && !event.altKey && event.key.toLowerCase() === 'j') {
                    event.preventDefault();
                    isOpen() ? close() : open();
                } else if (isOpen() && event.key === 'Escape') {
                    $('va-settings').hidden ? close() : toggleSettings(false);
                } else if (isOpen() && event.code === 'Space' && !event.repeat && !event.target.closest('input, button, a, label')) {
                    event.preventDefault();
                    talk();
                }
            });
            document.addEventListener('visibilitychange', () => (document.hidden ? stopWake() : startWake()));
            startWake();
        },
    };
})();
