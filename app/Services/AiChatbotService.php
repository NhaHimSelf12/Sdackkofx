<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Universal AI Chat Service for SKFX_AI_Support.
 *
 * Answers any general question (Khmer, English, trading, coding, daily life, etc.)
 * via Gemini (with automatic fallback from gemini-4-neon to live Gemini 3/Flash models
 * and optional OpenAI fallback), while staying aware of SdachKoFX / Goldwell Capital
 * membership & Admin support details.
 */
class AiChatbotService
{
    public const PRESET_MEMBERSHIP_TITLE = 'ចុះឈ្មោះបង្កើត Account trade ដើម្បីទទួលបាន membership';
    public const PRESET_ADMIN_TITLE = 'ទាក់ទងមកកាន់ Admin ផ្ទាល់ដើម្បីបង្កើតអោយ';

    /**
     * @param  array<int, array{role: string, text: string}>  $history
     * @return array{reply: string, model: string, preset?: string}
     */
    public function chat(string $message, array $history = []): array
    {
        $trimmed = trim($message);

        // Instant deterministic replies for the two preset titles (even if invoked via API)
        if ($trimmed === self::PRESET_MEMBERSHIP_TITLE) {
            return [
                'reply' => $this->membershipMessage(),
                'model' => 'instant-support',
                'preset' => 'membership',
            ];
        }

        if ($trimmed === self::PRESET_ADMIN_TITLE) {
            return [
                'reply' => $this->adminContactMessage(),
                'model' => 'instant-support',
                'preset' => 'admin',
            ];
        }

        $geminiKey = trim((string) config('services.gemini.key', ''));
        if ($geminiKey !== '') {
            $result = $this->callGemini($geminiKey, $trimmed, $history);
            if ($result !== null) {
                return $result;
            }
        }

        $openaiKey = trim((string) config('forex.openai_key', ''));
        if ($openaiKey !== '') {
            $result = $this->callOpenAi($openaiKey, $trimmed, $history);
            if ($result !== null) {
                return $result;
            }
        }

        return [
            'reply' => "សូមអភ័យទោស! ប្រព័ន្ធ AI កំពុងមមាញឹកមួយភ្លែត សូមសាកសួរម្តងទៀតក្នុងពេលបន្តិច ឬទាក់ទង Admin ផ្ទាល់តាម Telegram: https://t.me/Nhaluckyy168\n\nSorry, the AI service is briefly busy. Please try again in a moment or contact Admin directly at https://t.me/Nhaluckyy168.",
            'model' => 'fallback',
        ];
    }

    public function membershipMessage(): string
    {
        return "សូមអរគុណបងប្អូនដែលបានចូលរួមជាមួយសហគមន៍របស់យើង។ នៅទីនេះ បងប្អូនអាចទទួលបានការវិភាគទីផ្សារមាស (XAUUSD) ព័ត៌មាន Forex គំនិតក្នុងការជួញដូរ ចំណេះដឹង និងការណែនាំពី Admin។\n\n"
            ."💼 ប្រភេទគណនីជួញដូរ Goldwell Capital\n"
            ."🔹 Fix Spread 25 | Leverage 1:300\n"
            ."🔹 GW-KH | Spread 20 | Leverage 1:200\n"
            ."🔹 Standard | Spread 30–40 | Leverage 1:800\n\n"
            ."📲 បង្កើតគណនីជួញដូរ\n"
            ."🔗 App Goldwell VIP: https://apps.apple.com/kh/app/goldwell-vip/id6791821753\n"
            ."🔗 Link Referral: https://secure.goldwell.global/reffer/2026_iohwkkmc\n\n"
            ."⚠️ Forex Trading មានហានិភ័យខ្ពស់ អាចបណ្តាលឱ្យខាតបង់ប្រាក់ សូមជួញដូរដោយការប្រុងប្រយ័ត្ន និងគ្រប់គ្រងហានិភ័យឱ្យបានត្រឹមត្រូវ។\n\n"
            ."🔥 NhaFX-Signal | រួមគ្នារៀន រួមគ្នារីកចម្រើន 📈";
    }

    public function adminContactMessage(): string
    {
        return "សូមចុចលីងខាងក្រោមដើម្បីទាក់ទងមកកាន់ Admin ផ្ទាល់តាម Telegram សម្រាប់ជួយបង្កើតគណនីជួញដូរ និងចូលក្រុម Membership៖\n\n"
            ."👉 https://t.me/Nhaluckyy168";
    }

    /**
     * @param  array<int, array{role: string, text: string}>  $history
     * @return ?array{reply: string, model: string}
     */
    private function callGemini(string $apiKey, string $message, array $history): ?array
    {
        $primary = trim((string) config('services.gemini.chat_model', 'gemini-3-flash-preview')) ?: 'gemini-3-flash-preview';
        $fallbacks = [
            'gemini-3-flash-preview',
            'gemini-3.5-flash-lite',
            'gemini-flash-lite-latest',
            'gemini-4-neon',
        ];

        $models = array_values(array_unique(array_filter([$primary, ...$fallbacks])));

        $contents = [];
        foreach (array_slice($history, -10) as $turn) {
            $role = ($turn['role'] ?? 'user') === 'model' ? 'model' : 'user';
            $txt = trim((string) ($turn['text'] ?? ''));
            if ($txt === '') {
                continue;
            }
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => mb_substr($txt, 0, 1500)]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        foreach ($models as $index => $model) {
            $cooldownKey = "gemini.chat.cooldown.{$model}";
            if ($index < count($models) - 1 && Cache::has($cooldownKey)) {
                continue;
            }

            $genConfig = [
                'temperature' => 0.7,
                'maxOutputTokens' => 768,
            ];
            // Disable slow thinking tokens for instant conversational chat speed (~1.4s on Vercel)
            if (str_contains($model, 'gemini-3-flash')) {
                $genConfig['thinkingConfig'] = ['thinkingBudget' => 0];
            }

            $payload = [
                'systemInstruction' => [
                    'parts' => [['text' => $this->systemInstruction()]],
                ],
                'contents' => $contents,
                'generationConfig' => $genConfig,
            ];

            try {
                $response = Http::timeout(7)
                    ->withHeaders(['x-goog-api-key' => $apiKey])
                    ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);

                if ($response->status() === 400 && isset($payload['generationConfig']['thinkingConfig'])) {
                    unset($payload['generationConfig']['thinkingConfig']);
                    $response = Http::timeout(7)
                        ->withHeaders(['x-goog-api-key' => $apiKey])
                        ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $payload);
                }

                if ($response->successful()) {
                    $reply = $this->extractText($response->json());
                    if ($reply !== '') {
                        return [
                            'reply' => $reply,
                            'model' => $model,
                        ];
                    }
                    continue;
                }

                $status = $response->status();
                if ($status === 429) {
                    Cache::put($cooldownKey, true, now()->addMinutes(5));
                }
                Log::warning("SKFX_AI_Support Gemini model {$model} failed", ['status' => $status]);
            } catch (\Throwable $e) {
                Log::warning("SKFX_AI_Support Gemini model {$model} exception: ".$e->getMessage());
            }
        }

        return null;
    }

    /**
     * @param  array<int, array{role: string, text: string}>  $history
     * @return ?array{reply: string, model: string}
     */
    private function callOpenAi(string $apiKey, string $message, array $history): ?array
    {
        $messages = [
            ['role' => 'system', 'content' => $this->systemInstruction()],
        ];
        foreach (array_slice($history, -10) as $turn) {
            $role = ($turn['role'] ?? 'user') === 'model' ? 'assistant' : 'user';
            $txt = trim((string) ($turn['text'] ?? ''));
            if ($txt !== '') {
                $messages[] = ['role' => $role, 'content' => mb_substr($txt, 0, 1500)];
            }
        }
        $messages[] = ['role' => 'user', 'content' => $message];

        try {
            $model = (string) config('forex.openai_model', 'gpt-4o-mini');
            $response = Http::withToken($apiKey)
                ->timeout(18)
                ->post('https://api.openai.com/v1/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'max_tokens' => 800,
                ]);

            if ($response->successful()) {
                $reply = trim((string) $response->json('choices.0.message.content', ''));
                if ($reply !== '') {
                    return ['reply' => $reply, 'model' => $model];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('SKFX_AI_Support OpenAI fallback failed: '.$e->getMessage());
        }

        return null;
    }

    private function extractText(?array $json): string
    {
        if (! $json) {
            return '';
        }
        $parts = $json['candidates'][0]['content']['parts'] ?? [];
        $chunks = [];
        foreach ($parts as $part) {
            if (! empty($part['thought'])) {
                continue;
            }
            if (isset($part['text']) && is_string($part['text'])) {
                $chunks[] = $part['text'];
            }
        }

        return trim(implode("\n", $chunks));
    }

    private function systemInstruction(): string
    {
        return <<<'PROMPT'
You are SKFX_AI_Support, a friendly, smart, general-purpose AI assistant and official support bot for SdachKoFX (NhaFX-Signal).

Core behavior:
1. You can answer ANY question on ANY topic — just like a full external AI chatbot (Forex, Gold/XAUUSD, SMC/ICT/MSNR, news, math, coding, science, writing, translation, general knowledge, everyday advice). Never refuse harmless general questions.
2. Always reply in the SAME language the user writes in (natural, polite Khmer when asked in Khmer; clear English when asked in English).
3. Keep answers clear, structured, helpful, and easy to read in a chat window.

Official SdachKoFX / Membership info (share accurately whenever the user asks about opening a trading account, Goldwell Capital, membership, VIP group, or contacting Admin):
- Community: SdachKoFX / NhaFX-Signal (XAUUSD Gold analysis, Forex news, trading education & Admin guidance)
- Broker & Account Types (Goldwell Capital):
  • Fix Spread 25 | Leverage 1:300
  • GW-KH | Spread 20 | Leverage 1:200
  • Standard | Spread 30–40 | Leverage 1:800
- App Goldwell VIP (App Store): https://apps.apple.com/kh/app/goldwell-vip/id6791821753
- Referral Registration Link: https://secure.goldwell.global/reffer/2026_iohwkkmc
- Direct Admin Telegram (help create account): https://t.me/Nhaluckyy168
- Telegram Community: https://t.me/+74M0KgMxstFkYjY1
- Always remind traders briefly that Forex trading carries high risk when giving trading advice.
PROMPT;
    }
}
