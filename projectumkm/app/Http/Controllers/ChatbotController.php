<?php

namespace App\Http\Controllers;

use App\Exceptions\ChatbotUnavailableException;
use App\Models\Business;
use App\Services\GeminiChatbot;
use App\Services\StockSimulationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ChatbotController extends Controller
{
    public function index(Request $request): View
    {
        $history = session('chatbot.history', []);
        $history = is_array($history)
            ? array_values(array_filter(
                $history,
                fn ($turn) => is_array($turn)
                    && in_array($turn['role'] ?? null, ['user', 'model'], true)
                    && is_string($turn['text'] ?? null)
            ))
            : [];

        return view('chatbot.index', [
            'chatHistory' => $history,
            'business' => $request->user()?->business,
        ]);
    }

    public function sendMessage(Request $request, GeminiChatbot $chatbot): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'ai_consent' => ['required', 'accepted'],
        ]);

        if (blank(config('chatbot.api_key'))) {
            return response()->json([
                'message' => 'Chat AI belum aktif. Tambahkan GEMINI_API_KEY untuk memulai percakapan.',
            ], 503);
        }

        $history = $request->session()->get('chatbot.history', []);

        try {
            $reply = $chatbot->reply($history, $validated['message']);
        } catch (ChatbotUnavailableException) {
            return response()->json([
                'message' => 'Asisten AI belum dapat memberikan jawaban yang tervalidasi. Periksa koneksi atau coba lagi.',
            ], 503);
        }

        $history[] = ['role' => 'user', 'text' => $validated['message']];
        $history[] = ['role' => 'model', 'text' => $reply];
        $request->session()->put(
            'chatbot.history',
            array_slice($history, -((int) config('chatbot.max_history_messages', 10)))
        );
        $request->session()->put('chatbot.ai_consent', true);

        return response()->json(['reply' => $reply]);
    }

    public function simulate(Request $request, StockSimulationService $simulator): JsonResponse
    {
        $business = $request->user()?->business;

        if (! $business instanceof Business) {
            return response()->json([
                'message' => 'Lengkapi profil usaha di Pengaturan sebelum memulai simulasi.',
            ], 409);
        }

        $input = $request->validate([
            'product' => ['required', 'string', 'max:80'],
            'unit' => ['required', 'string', 'max:20'],
            'current_stock' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'average_daily_sales' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'lead_time_days' => ['required', 'integer', 'between:1,365'],
            'safety_stock' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'in_transit' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'order_interval_days' => ['required', 'integer', 'between:1,365'],
            'unit_purchase_price' => ['required', 'numeric', 'gt:0', 'max:100000000000'],
            'pack_size' => ['required', 'integer', 'between:1,1000000'],
            'ai_consent' => ['required', 'accepted'],
        ]);

        unset($input['ai_consent']);
        $input['regency_city'] = $business->regency_city;
        $input['district'] = $business->district;
        $simulation = $simulator->calculate($input);

        $request->session()->put('chatbot.simulation', [
            'input' => $input,
            'result' => $simulation,
        ]);
        $request->session()->put('chatbot.ai_consent', true);
        $request->session()->forget(['chatbot.decision', 'chatbot.evaluation']);

        return response()->json(['simulation' => $simulation]);
    }

    public function analyze(Request $request, GeminiChatbot $chatbot): JsonResponse
    {
        $request->validate([
            'ai_consent' => ['required', 'accepted'],
        ]);

        $type = $request->validate([
            'type' => ['required', 'in:simulation,evaluation'],
        ])['type'];

        if (! $request->session()->get('chatbot.ai_consent', false)) {
            return response()->json([
                'message' => 'Setujui pengiriman ringkasan sebelum meminta penjelasan AI.',
            ], 403);
        }

        $simulation = $request->session()->get('chatbot.simulation.result');
        $evaluation = $request->session()->get('chatbot.evaluation');

        if (! is_array($simulation) || ($type === 'evaluation' && ! is_array($evaluation))) {
            return response()->json([
                'message' => 'Data hasil hitung belum tersedia untuk dianalisis.',
            ], 409);
        }

        if (blank(config('chatbot.api_key'))) {
            return response()->json([
                'message' => 'Perhitungan tetap tersedia. Tambahkan GEMINI_API_KEY untuk mengaktifkan penjelasan AI.',
            ], 503);
        }

        try {
            $analysis = $type === 'simulation'
                ? $chatbot->explainSimulation($simulation)
                : $chatbot->explainEvaluation($evaluation);
        } catch (ChatbotUnavailableException) {
            return response()->json([
                'message' => 'Perhitungan tetap tersedia, tetapi penjelasan AI belum dapat divalidasi. Coba lagi nanti.',
            ], 503);
        }

        return response()->json(['analysis' => $analysis]);
    }

    public function decide(Request $request): JsonResponse
    {
        $decision = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
        ])['decision'];

        if (! $request->session()->has('chatbot.simulation')) {
            return response()->json([
                'message' => 'Jalankan simulasi sebelum menyimpan keputusan.',
            ], 409);
        }

        $request->session()->put('chatbot.decision', [
            'decision' => $decision,
            'saved_at' => now()->toIso8601String(),
        ]);
        $request->session()->forget('chatbot.evaluation');

        return response()->json([
            'decision' => $decision,
            'message' => $decision === 'approved'
                ? 'Keputusan setuju disimpan. Pantau usaha, lalu catat realisasi untuk evaluasi.'
                : 'Keputusan menolak disimpan. Anda tetap dapat memantau usaha dan mengevaluasi hasilnya.',
        ]);
    }

    public function evaluate(Request $request, StockSimulationService $simulator): JsonResponse
    {
        $actualSales = $request->validate([
            'actual_sales' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ])['actual_sales'];

        $savedSimulation = $request->session()->get('chatbot.simulation');
        $savedDecision = $request->session()->get('chatbot.decision');

        if (! is_array($savedSimulation) || ! is_array($savedDecision)) {
            return response()->json([
                'message' => 'Simpan keputusan simulasi sebelum memulai evaluasi.',
            ], 409);
        }

        $evaluation = $simulator->evaluate(
            $savedSimulation['result'],
            (float) $actualSales
        );
        $request->session()->put('chatbot.evaluation', $evaluation);

        return response()->json(['evaluation' => $evaluation]);
    }

    public function reset(Request $request): JsonResponse
    {
        $request->session()->forget([
            'chatbot.simulation',
            'chatbot.decision',
            'chatbot.evaluation',
            'chatbot.ai_consent',
        ]);

        return response()->json(['message' => 'Data sesi simulasi dihapus.']);
    }
}
