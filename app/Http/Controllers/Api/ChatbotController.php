<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AiChatbotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChatbotController extends Controller
{
    public function respond(Request $request, AiChatbotService $chatbot): JsonResponse
    {
        @set_time_limit(45);

        $data = $request->validate([
            'message' => ['required', 'string', 'min:1', 'max:2000'],
            'history' => ['nullable', 'array', 'max:12'],
            'history.*.role' => ['required_with:history', 'in:user,model'],
            'history.*.text' => ['required_with:history', 'string', 'max:2000'],
        ]);

        $result = $chatbot->chat(
            message: $data['message'],
            history: $data['history'] ?? [],
        );

        return response()->json([
            'ok' => true,
            'reply' => $result['reply'],
            'model' => $result['model'],
            'preset' => $result['preset'] ?? null,
        ]);
    }
}
