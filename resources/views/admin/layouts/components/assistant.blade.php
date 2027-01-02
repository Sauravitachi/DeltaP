@use(App\Http\Controllers\Admin\Work\AssistantController)

@php
    $name = config('settings.brand_name');
    $first = Str::before(auth()->user()->name, ' ');
    $ticks = collect(range(0, 71))->map(fn ($i) => $i * 5);
@endphp

<link rel="stylesheet" href="{{ asset('assets/theme/assistant.css') . '?v=' . @filemtime(public_path('assets/theme/assistant.css')) }}">

<button class="va-launch" id="va-launch" type="button" aria-label="Open the voice assistant" title="Voice assistant (Ctrl+J)"><span></span></button>

<div class="va" id="va" role="dialog" aria-modal="true" aria-label="Voice assistant" data-state="idle" hidden>
    <header class="va-top">
        <strong>{{ $name }}</strong>
        <time id="va-clock"></time>
        <button type="button" id="va-settings-btn" aria-label="Assistant settings" aria-expanded="false" aria-controls="va-settings"><i class="ti ti-adjustments-horizontal"></i></button>
        <button type="button" id="va-mute" aria-label="Mute the voice" aria-pressed="false"><i class="ti ti-volume"></i></button>
        <button type="button" id="va-close" aria-label="Close the assistant"><i class="ti ti-x"></i></button>
    </header>

    <div class="va-log" id="va-log"><p class="va-dim">Your commands and my answers appear here.</p></div>

    <main class="va-main">
        <button type="button" class="va-orb" id="va-orb" aria-label="Talk to the assistant">
            <svg viewBox="-110 -110 220 220" aria-hidden="true">
                <g class="va-ticks">@foreach ($ticks as $angle)<line x1="0" y1="{{ $angle % 30 ? -102 : -106 }}" x2="0" y2="-97" transform="rotate({{ $angle }})" />@endforeach</g>
                <circle class="va-ring-a" r="84" />
                <circle class="va-ring-b" r="70" />
                <path class="va-tri" d="M0 -40 L34.6 20 L-34.6 20 Z" />
                <circle class="va-core-ring" r="27" />
            </svg>
            <span class="va-core"></span>
        </button>
        <p class="va-state"><span id="va-state">Tap the circle or press space to talk</span><span id="va-conversation" hidden>Conversation on, say "bas" to stop</span></p>
        <p class="va-line" id="va-line" aria-live="polite"></p>
    </main>

    <aside class="va-panels" id="va-panels"></aside>

    <section class="va-settings" id="va-settings" aria-label="Assistant settings" hidden>
        <h2>Settings</h2>
        <h3>Language: I listen and reply in</h3>
        <div class="va-choice" data-setting="language">
            <button type="button" value="hi" lang="hi">हिंदी</button><button type="button" value="hinglish">Hinglish</button><button type="button" value="en">English</button>
        </div>
        <h3>Voice</h3>
        @if (config('services.openai.api_key'))
            <div class="va-choice" data-setting="engine">
                <button type="button" value="openai">Human (OpenAI)</button><button type="button" value="browser">Browser (free)</button>
            </div>
            <div class="va-voices" data-setting="voice">
                @foreach (AssistantController::VOICES as $voice)<button type="button" value="{{ $voice }}">{{ ucfirst($voice) }}</button>@endforeach
            </div>
            <p class="va-dim">Tap a voice to hear it. OpenAI voices are charged to your OpenAI account.</p>
        @else
            <p class="va-dim">Using your browser's free voice.</p>
        @endif
        <label><input type="checkbox" data-setting="wake"><span><b>Wake word "{{ config('settings.assistant_wake_word') }}"</b>While this tab is open, say "{{ config('settings.assistant_wake_word') }}" and I open and listen. Keeps the microphone on.</span></label>
        <label><input type="checkbox" data-setting="briefing"><span><b>Morning briefing</b>Brief me the first time I open the assistant each day.</span></label>
    </section>

    <footer class="va-foot">
        <div class="va-chips" id="va-chips">
            @foreach (['Brief me', 'Aaj kaun late aaya?', 'Pipeline kaisi chal rahi hai?', 'Sabki checklist kaisi chal rahi hai?', 'Meri meetings dikhao', 'Mera check in karo'] as $chip)<button type="button">{{ $chip }}</button>@endforeach
        </div>
        <form id="va-form">
            <button type="button" id="va-mic" aria-label="Talk"><i class="ti ti-microphone"></i></button>
            <input id="va-input" maxlength="1000" autocomplete="off" aria-label="Tell me what to do" placeholder='Tell me what to do, {{ $first }}. For example: task bana do ki client ko call karna hai'>
            <button aria-label="Send"><i class="ti ti-send"></i></button>
        </form>
        <p class="va-keys">Ctrl+J open, Space talk, Esc close</p>
    </footer>
</div>

<script src="{{ asset('assets/theme/assistant.js') . '?v=' . @filemtime(public_path('assets/theme/assistant.js')) }}"></script>
<script>
    VoiceAssistant.init({
        askUrl: @js(route('admin.assistant.ask')),
        speakUrl: @js(config('services.openai.api_key') ? route('admin.assistant.speak') : null),
        name: @js($first),
        userId: @js(auth()->id()),
        wakeWord: @js(config('settings.assistant_wake_word')),
    });
</script>
