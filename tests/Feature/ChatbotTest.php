<?php

namespace Tests\Feature;

use App\Services\AiChatbotService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::call('migrate:fresh');
        Cache::flush();

        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-4-neon',
            'services.gemini.vision_fallbacks' => ['gemini-3-flash-preview', 'gemini-3.5-flash-lite'],
        ]);
    }

    public function test_frontend_renders_skfx_ai_support_widget_and_both_preset_titles(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('SKFX_AI_Support')
            ->assertSee(AiChatbotService::PRESET_MEMBERSHIP_TITLE)
            ->assertSee(AiChatbotService::PRESET_ADMIN_TITLE)
            ->assertSee('/api/chatbot');
    }

    public function test_chatbot_api_returns_exact_membership_and_admin_preset_replies(): void
    {
        $membershipRes = $this->postJson('/api/chatbot', [
            'message' => AiChatbotService::PRESET_MEMBERSHIP_TITLE,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('preset', 'membership');

        $membershipReply = (string) $membershipRes->json('reply');
        $this->assertStringContainsString('Goldwell Capital', $membershipReply);
        $this->assertStringContainsString('https://apps.apple.com/kh/app/goldwell-vip/id6791821753', $membershipReply);
        $this->assertStringContainsString('https://secure.goldwell.global/reffer/2026_iohwkkmc', $membershipReply);

        $adminRes = $this->postJson('/api/chatbot', [
            'message' => AiChatbotService::PRESET_ADMIN_TITLE,
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('preset', 'admin');

        $this->assertStringContainsString('https://t.me/Nhaluckyy168', (string) $adminRes->json('reply'));
    }

    public function test_chatbot_api_answers_any_general_question_with_gemini_fallback_and_ignores_thoughts(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/v1beta/models/gemini-4-neon:generateContent' => Http::response([
                'error' => ['code' => 429, 'message' => 'Quota exceeded'],
            ], 429),
            'generativelanguage.googleapis.com/v1beta/models/gemini-3-flash-preview:generateContent' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [
                            ['thought' => true, 'text' => 'Internal thinking...'],
                            ['text' => 'XAUUSD គឺជាគូរូបិយប័ណ្ណតំណាងឱ្យតម្លៃមាសធៀបនឹងប្រាក់ដុល្លារអាមេរិក (USD)។'],
                        ],
                    ],
                ]],
            ], 200),
        ]);

        $this->postJson('/api/chatbot', [
            'message' => 'តើ XAUUSD ជាអ្វី?',
            'history' => [
                ['role' => 'user', 'text' => 'សួស្តី'],
                ['role' => 'model', 'text' => 'សួស្តី! តើខ្ញុំអាចជួយអ្វីបាន?'],
            ],
        ])->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('model', 'gemini-3-flash-preview')
            ->assertJsonPath('reply', 'XAUUSD គឺជាគូរូបិយប័ណ្ណតំណាងឱ្យតម្លៃមាសធៀបនឹងប្រាក់ដុល្លារអាមេរិក (USD)។');
    }

    public function test_chatbot_api_validates_empty_message(): void
    {
        $this->postJson('/api/chatbot', [
            'message' => '',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('message');
    }
}
