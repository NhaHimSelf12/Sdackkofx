<?php

namespace App\Http\Controllers;

use App\Models\ChartAnalysis;
use App\Services\GeminiVisionSignalService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class SignalVisionController extends Controller
{
    private const ALLOWED_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif', 'heic', 'heif', 'jfif', 'tif', 'tiff',
    ];

    public function analyze(
        Request $request,
        GeminiVisionSignalService $vision,
        TelegramService $telegram,
    ) {
        @set_time_limit(120);

        $validated = $request->validate([
            'chart_image' => [
                'required',
                'file',
                'max:12288',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        $fail('Please upload a valid image file.');
                        return;
                    }
                    $mime = strtolower((string) ($value->getMimeType() ?: ''));
                    $ext = strtolower((string) $value->getClientOriginalExtension());
                    if (! str_starts_with($mime, 'image/') && ! in_array($ext, self::ALLOWED_EXTENSIONS, true)) {
                        $fail('Please upload an image file (PNG, JPG, WEBP, GIF, BMP, AVIF, or HEIC).');
                    }
                },
            ],
            'symbol' => ['nullable', 'string', 'max:20'],
            'user_note' => ['nullable', 'string', 'max:500'],
        ], [
            'chart_image.required' => 'Please select, drop, or paste an image (Chart or News screenshot) first.',
            'chart_image.max' => 'Image size must be 12 MB or smaller.',
        ]);

        try {
            $analysis = $vision->analyzeAndStore(
                file: $request->file('chart_image'),
                preferredSymbol: $validated['symbol'] ?? null,
                userNote: $validated['user_note'] ?? null,
                user: $request->user(),
            );

            $analysis->load(['market', 'signal']);

            // Send XAUUSD AI Vision signal to Telegram if Admin uploaded it
            if ($analysis->signal && strtoupper((string) ($analysis->market->symbol ?? '')) === 'XAUUSD' && $request->user()?->isAdmin()) {
                try {
                    $telegram->sendSignals(collect([$analysis->signal]));
                } catch (\Throwable $e) {
                    Log::warning('Telegram AI Vision alert skipped: '.$e->getMessage());
                }
            }

            $modelLabel = strtoupper((string) ($analysis->model_used ?? 'GEMINI'));
            if ($analysis->signal) {
                $msg = sprintf(
                    'Gemini Vision (%s) dropped %s %s signal (%d%% confidence) with Entry Reason!',
                    $modelLabel,
                    strtoupper($analysis->direction),
                    $analysis->detected_symbol ?? 'MARKET',
                    $analysis->confidence
                );
            } else {
                $msg = sprintf(
                    'Gemini Vision (%s) analyzed your image — see the full explanation below.',
                    $modelLabel
                );
            }

            return redirect()
                ->route('signals.index', ['analysis' => $analysis->id])
                ->with('success', $msg)
                ->with('vision_analysis_id', $analysis->id);
        } catch (\Throwable $e) {
            Log::error('Gemini Vision upload analysis failed: '.$e->getMessage());

            return back()
                ->withInput($request->only('symbol', 'user_note'))
                ->with('warning', 'AI Image Analysis could not complete: '.$e->getMessage());
        }
    }

    public function destroy(Request $request, ChartAnalysis $analysis)
    {
        $user = $request->user();
        abort_unless($user && ($user->isAdmin() || $analysis->user_id === $user->id), 403);

        $analysis->delete();

        return redirect()
            ->route('signals.index')
            ->with('success', 'Removed uploaded image analysis from history.');
    }
}
