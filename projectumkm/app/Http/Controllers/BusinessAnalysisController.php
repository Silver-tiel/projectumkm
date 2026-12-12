<?php

namespace App\Http\Controllers;

use App\Exceptions\ChatbotUnavailableException;
use App\Models\Business;
use App\Models\Product;
use App\Models\Suggestion;
use App\Services\BusinessAnalysisService;
use App\Services\GeminiChatbot;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BusinessAnalysisController extends Controller
{
    public function run(
        Request $request,
        BusinessAnalysisService $analysisService,
        GeminiChatbot $chatbot
    ): JsonResponse {
        $validated = $request->validate([
            'analysis_type' => ['required', Rule::in(array_keys(BusinessAnalysisService::types()))],
            'product_id' => ['nullable', 'integer'],
            'from_date' => ['required', 'date', 'before_or_equal:today'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date', 'before_or_equal:today'],
            'continue_with_limited_data' => ['nullable', 'boolean'],
            'ai_consent' => ['required', 'accepted'],
        ]);
        $business = $request->user()?->business;
        abort_unless($business instanceof Business, 409, 'Lengkapi profil usaha sebelum menjalankan analisis.');

        $product = null;
        if ($validated['product_id'] !== null) {
            $product = $business->products()->findOrFail($validated['product_id']);
        }

        $days = CarbonImmutable::parse($validated['from_date'])
            ->diffInDays(CarbonImmutable::parse($validated['to_date']));
        if ($days > 365) {
            return response()->json([
                'message' => 'Pilih periode paling lama satu tahun.',
            ], 422);
        }

        $analysis = $analysisService->analyze(
            $business,
            $validated['analysis_type'],
            $product,
            $validated['from_date'],
            $validated['to_date']
        );
        $analysis['product_context'] = $product instanceof Product
            ? ['name' => $product->name, 'unit' => $product->unit]
            : null;

        $needsConfirmation = $analysis['confidence'] === 'rendah'
            || $analysis['quality']['status'] !== 'Cukup'
            || $analysis['missing_data'] !== [];

        if ($needsConfirmation && ! ($validated['continue_with_limited_data'] ?? false)) {
            return response()->json([
                'analysis' => $analysis,
                'needs_confirmation' => true,
                'message' => 'Data masih terbatas. Tinjau catatan kualitas, lalu setujui jika ingin meminta penjelasan AI.',
            ]);
        }

        if (blank(config('chatbot.api_key'))) {
            return response()->json([
                'analysis' => $analysis,
                'needs_confirmation' => false,
                'ai_error' => 'Penjelasan AI belum aktif. Tambahkan GEMINI_API_KEY; hasil hitung tetap tersedia.',
            ]);
        }

        try {
            $explanation = $chatbot->explainBusinessAnalysis($analysis);
        } catch (ChatbotUnavailableException) {
            return response()->json([
                'analysis' => $analysis,
                'needs_confirmation' => false,
                'ai_error' => 'Gemini belum dapat menjelaskan hasil. Hasil hitung tetap tersedia; coba lagi nanti.',
            ]);
        }

        $suggestion = $business->suggestions()->create([
            'analysis_type' => $validated['analysis_type'],
            'status' => Suggestion::STATUS_PENDING,
            'body' => $explanation,
            'result' => $analysis,
        ]);

        return response()->json([
            'analysis' => $analysis,
            'explanation' => $explanation,
            'needs_confirmation' => false,
            'suggestion' => [
                'id' => $suggestion->id,
                'status' => $suggestion->status,
                'body' => $suggestion->body,
            ],
        ]);
    }

    public function decideSuggestion(Request $request, Suggestion $suggestion): JsonResponse
    {
        $business = $request->user()?->business;
        abort_unless($business instanceof Business && $suggestion->business_id === $business->id, 404);
        abort_unless($suggestion->status === Suggestion::STATUS_PENDING, 409, 'Saran ini sudah diputuskan.');

        $decision = $request->validate([
            'decision' => ['required', Rule::in([Suggestion::STATUS_APPROVED, Suggestion::STATUS_REJECTED])],
        ])['decision'];

        $suggestion->forceFill([
            'status' => $decision,
            'decided_at' => now(),
        ])->save();

        return response()->json([
            'status' => $suggestion->status,
            'message' => $decision === Suggestion::STATUS_APPROVED
                ? 'Saran disetujui. Tidak ada perubahan stok atau transaksi yang dilakukan otomatis.'
                : 'Saran ditolak. Tidak ada perubahan pada catatan usaha.',
        ]);
    }

    public function reviseSuggestion(
        Request $request,
        Suggestion $suggestion,
        GeminiChatbot $chatbot
    ): JsonResponse {
        $business = $request->user()?->business;
        abort_unless($business instanceof Business && $suggestion->business_id === $business->id, 404);
        abort_unless($suggestion->status === Suggestion::STATUS_PENDING, 409, 'Saran ini sudah diputuskan.');

        $validated = $request->validate([
            'user_note' => ['required', 'string', 'max:2000'],
            'ai_consent' => ['required', 'accepted'],
        ]);

        if (blank(config('chatbot.api_key'))) {
            return response()->json([
                'message' => 'Gemini belum aktif. Catatan perubahan tidak disimpan; tambahkan GEMINI_API_KEY lalu coba lagi.',
            ], 503);
        }

        try {
            $revisedBody = $chatbot->reviseBusinessAnalysis(
                $suggestion->result ?? [],
                $suggestion->body,
                $validated['user_note']
            );
        } catch (ChatbotUnavailableException) {
            return response()->json([
                'message' => 'Gemini belum dapat memperbarui saran. Catatan dan saran yang ada belum diubah.',
            ], 503);
        }

        $suggestion->forceFill([
            'body' => $revisedBody,
            'user_note' => $validated['user_note'],
        ])->save();

        return response()->json([
            'status' => $suggestion->status,
            'body' => $suggestion->body,
            'message' => 'Saran diperbarui dan tetap menunggu keputusan. Perubahan belum diterapkan ke catatan usaha.',
        ]);
    }
}
