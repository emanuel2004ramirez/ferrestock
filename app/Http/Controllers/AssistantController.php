<?php

namespace App\Http\Controllers;

use App\FerreStock\Ai\AssistantUnavailable;
use App\FerreStock\Ai\BusinessAssistantService;
use App\FerreStock\RuleViolation;
use App\Http\Requests\AssistantRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Módulo complementario: si falla o está deshabilitado, devuelve un mensaje en español y el resto de FerreStock sigue igual.
 * La conversación vive en la sesión de la web; la API es sin estado.
 */
class AssistantController extends Controller
{
    private const THREAD = 'assistant.thread';

    public function __construct(private BusinessAssistantService $assistant) {}

    public function index(Request $request): View|JsonResponse
    {
        abort_unless($request->user()?->active, 403);
        $user = $request->user();
        $suggestions = $this->assistant->suggestions($user);

        if ($request->is('api/*')) {
            return response()->json(['data' => ['enabled' => $this->assistant->enabled(), 'suggestions' => $suggestions]]);
        }

        return view('assistant.index', [
            'user' => $user, 'suggestions' => $suggestions, 'enabled' => $this->assistant->enabled(),
            'thread' => $request->session()->get(self::THREAD, []),
        ]);
    }

    public function message(AssistantRequest $request): JsonResponse
    {
        $stateless = $request->is('api/*');
        $thread = $stateless ? [] : $request->session()->get(self::THREAD, []);
        $history = array_map(fn (array $entry) => ['role' => $entry['role'], 'text' => $entry['text']], $thread);

        try {
            $answer = $this->assistant->ask($request->user(), $request->validated('message'), $history);
        } catch (AssistantUnavailable $exception) {
            return response()->json(['message' => $exception->getMessage(), 'reason' => $exception->reason], $exception->status());
        } catch (RuleViolation $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        if (! $stateless) {
            $thread[] = ['role' => 'user', 'text' => $request->validated('message')];
            $thread[] = ['role' => 'model', 'text' => $answer['reply'], 'tables' => $answer['tables'], 'links' => $answer['links'], 'actions' => $answer['actions']];
            $request->session()->put(self::THREAD, array_slice($thread, -30));
        }

        return response()->json(['data' => $answer]);
    }

    public function confirm(AssistantRequest $request): JsonResponse
    {
        try {
            $result = $this->assistant->confirmQuote($request->user(), $request->validated('token'));
        } catch (RuleViolation $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['data' => $result + ['message' => 'Borrador de cotización #'.$result['quote_id'].' creado por L '.$result['total'].'.']], 201);
    }

    public function reset(Request $request): JsonResponse
    {
        if (! $request->is('api/*')) {
            $request->session()->forget(self::THREAD);
        }

        return response()->json(['data' => ['thread' => []]]);
    }
}
