<?php

namespace App\Http\Controllers\Admin\Work;

use App\Constants\Permission;
use App\Services\Work\Assistant\Assistant;
use App\Services\Work\Assistant\BasicCommands;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class AssistantController extends \App\Foundation\Controller
{
    public const VOICES = ['coral', 'nova', 'shimmer', 'sage', 'alloy', 'ash', 'ballad', 'echo', 'fable', 'onyx', 'verse'];

    private const HISTORY = 'assistant_history';

    /** Changes waiting for a yes, and for how many minutes they wait. */
    private const WAITING = 'assistant_waiting';

    private const WAIT_MINUTES = 10;

    public static function middleware(): array
    {
        return [permit(Permission::ASSISTANT_USE)];
    }

    public function ask(Request $request, Assistant $assistant, BasicCommands $basic): JsonResponse
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:1000'],
            'language' => ['required', Rule::in(array_keys(Assistant::LANGUAGES))],
            'fresh' => ['nullable', 'boolean'],
            // Passwords typed on screen: for each waiting change, field => value. Never given to the AI or the history.
            'secrets' => ['nullable', 'array'],
            'secrets.*' => ['array'],
            'secrets.*.*' => ['nullable', 'string', 'max:255'],
        ]);
        $history = $request->boolean('fresh') ? [] : $request->session()->get(self::HISTORY, []);
        $user = $request->user();

        // Used once. Anything but a clear yes drops the change, and only this request decides, never the model.
        $waiting = $request->session()->pull(self::WAITING);
        $isOpen = $waiting && $waiting['user'] === $user->id && $waiting['until'] >= now()->timestamp && ! $request->boolean('fresh');
        $decision = $isOpen ? $basic->decision($data['text']) : null;

        if ($decision) {
            foreach ($waiting['changes'] as $i => $change) {
                $typed = array_filter(Arr::only($data['secrets'][$i] ?? [], $change['secrets']), fn (?string $value): bool => filled($value));

                if (count($typed) < count($change['secrets'])) {
                    $request->session()->put(self::WAITING, $waiting);

                    return response()->json([
                        'reply' => $basic->typeSecret($data['language']), 'panels' => [], 'changed' => false, 'url' => null, 'waiting' => $this->shown($waiting['changes']),
                    ]);
                }
                if ($typed) {
                    $waiting['changes'][$i]['fields'] = [...$change['fields'], ...$typed];
                }
            }
        }

        $answer = match ($decision) {
            true => $assistant->confirmed($user, $waiting['changes'], $data['language'], $history),
            false => ['reply' => $basic->cancelled($data['language']), 'panels' => [], 'changed' => false, 'url' => null, 'waiting' => []],
            null => $assistant->ask($user, $data['text'], $data['language'], $history),
        };

        if ($answer['waiting']) {
            $request->session()->put(self::WAITING, [
                'user' => $user->id, 'until' => now()->addMinutes(self::WAIT_MINUTES)->timestamp, 'changes' => $answer['waiting'],
            ]);
            $answer['waiting'] = $this->shown($answer['waiting']);
        }

        // Enough to understand "and yesterday?" or "yes, do it"
        $request->session()->put(self::HISTORY, array_slice([
            ...$history,
            ['role' => 'user', 'text' => $data['text']],
            ['role' => 'model', 'text' => $answer['reply']],
        ], -8));

        return response()->json($answer);
    }

    /** What the person sees of the changes they are asked about. */
    private function shown(array $changes): array
    {
        return array_map(fn (array $change): array => Arr::only($change, ['title', 'details', 'secrets']), $changes);
    }

    /**
     * A natural voice, for offices that added an OpenAI key. Everyone else hears the browser's own voice.
     */
    public function speak(Request $request): Response
    {
        $data = $request->validate([
            'text' => ['required', 'string', 'max:1000'],
            'voice' => ['required', Rule::in(self::VOICES)],
        ]);
        $key = config('services.openai.api_key');
        abort_unless($key, 404);

        try {
            $audio = Http::timeout(20)->withToken($key)->post('https://api.openai.com/v1/audio/speech', [
                'model' => config('services.openai.speech_model'),
                'voice' => $data['voice'],
                'input' => $data['text'],
                'response_format' => 'mp3',
            ]);
        } catch (ConnectionException) {
            abort(502);
        }

        if ($audio->failed()) {
            Log::warning('Voice assistant: OpenAI speech failed', ['status' => $audio->status()]);
            abort(502);
        }

        return response($audio->body(), 200, ['Content-Type' => 'audio/mpeg', 'Cache-Control' => 'no-store']);
    }
}
