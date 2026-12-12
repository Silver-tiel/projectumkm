<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ChatbotTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
    }

    public function test_dashboard_shows_the_simulation_flow_and_ai_consent(): void
    {
        $this->get('/')
            ->assertRedirect(route('chatbot.index'));

        $this->get('/chatbot')
            ->assertOk()
            ->assertSee('Mari bicarakan usaha Anda')
            ->assertSee('Selamat datang! Apa yang ingin Anda lakukan hari ini?')
            ->assertSee('Mulai simulasi stok')
            ->assertSee('Tulis pesan atau jawaban')
            ->assertSee('catatan usaha dan hasil hitung dikirim ke Gemini')
            ->assertSee('Data harga pasar/BPS belum terhubung');
    }

    public function test_business_location_is_saved_in_settings_and_used_by_simulation(): void
    {
        $this->get('/settings')
            ->assertOk()
            ->assertSee('Profil usaha')
            ->assertSee('Simpan profil usaha');

        $this->saveBusinessProfile();

        $this->get('/chatbot')
            ->assertOk()
            ->assertSee('Sumbersari, Kabupaten Jember')
            ->assertDontSee('Belum diatur.');

        $this->postJson('/chatbot/simulations', $this->simulationInput([
            'regency_city' => 'Kabupaten lain',
            'district' => 'Kecamatan lain',
        ]))
            ->assertOk()
            ->assertJsonPath('simulation.regency_city', 'Kabupaten Jember')
            ->assertJsonPath('simulation.district', 'Sumbersari');
    }

    public function test_stock_simulation_requires_a_business_profile(): void
    {
        $this->postJson('/chatbot/simulations', $this->simulationInput())
            ->assertStatus(409)
            ->assertJsonPath('message', 'Lengkapi profil usaha di Pengaturan sebelum memulai simulasi.');
    }

    public function test_owner_can_save_and_review_owned_business_records(): void
    {
        $this->saveBusinessProfile();

        $this->get(route('business-data.index'))
            ->assertOk()
            ->assertSee('Data untuk analisis')
            ->assertSee('Belum ada barang');

        $this->post(route('business-data.products.store'), [
            'name' => 'Beras',
            'unit' => 'kg',
            'cost_price' => 10000,
            'selling_price' => 12000,
            'opening_stock' => 20,
            'in_transit_quantity' => 0,
            'lead_time_days' => 3,
            'safety_stock' => 5,
            'order_interval_days' => 7,
            'pack_size' => 1,
            'prices_as_of' => today()->toDateString(),
        ])
            ->assertRedirect(route('business-data.index'))
            ->assertSessionHasNoErrors();

        $productId = DB::table('products')->where('name', 'Beras')->value('id');
        $this->assertNotNull($productId);

        $this->post(route('business-data.sales.store'), [
            'product_id' => $productId,
            'sold_on' => today()->subDay()->toDateString(),
            'quantity' => 2,
            'unit_price' => 12000,
            'is_paid' => 1,
        ])
            ->assertRedirect(route('business-data.index'))
            ->assertSessionHasNoErrors();

        $this->get(route('business-data.index'))
            ->assertOk()
            ->assertSee('Beras')
            ->assertSee('Riwayat penjualan terbaru (1)')
            ->assertSee('sudah dibayar');
    }

    public function test_it_supports_conversation_with_context_after_explicit_consent(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');

        Http::fake([
            '*' => Http::sequence()
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Mulailah dari barang yang paling cepat habis.']]]]]])
                ->push(['candidates' => [['content' => ['parts' => [['text' => 'Catat penjualan barang tersebut setiap hari.']]]]]]),
        ]);

        $this->postJson('/chatbot/messages', [
            'message' => 'Bagaimana mulai mengatur stok?',
            'ai_consent' => 'yes',
        ])
            ->assertOk()
            ->assertJsonPath('reply', 'Mulailah dari barang yang paling cepat habis.');

        $this->postJson('/chatbot/messages', [
            'message' => 'Apa langkah berikutnya?',
            'ai_consent' => 'yes',
        ])
            ->assertOk()
            ->assertJsonPath('reply', 'Catat penjualan barang tersebut setiap hari.');

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-api-key')
            && data_get($request->data(), 'contents.0.parts.0.text') === 'Bagaimana mulai mengatur stok?');
        Http::assertSent(fn (Request $request) => data_get($request->data(), 'contents.0.role') === 'user'
            && data_get($request->data(), 'contents.1.role') === 'model'
            && data_get($request->data(), 'contents.1.parts.0.text') === 'Mulailah dari barang yang paling cepat habis.'
            && data_get($request->data(), 'contents.2.parts.0.text') === 'Apa langkah berikutnya?');
        $this->assertCount(4, session('chatbot.history'));
    }

    public function test_conversation_requires_consent_before_sending_to_gemini(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake();

        $this->postJson('/chatbot/messages', ['message' => 'Halo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ai_consent');

        Http::assertNothingSent();
    }

    public function test_conversation_rejects_numeric_ai_output_without_backend_calculation(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Laba meningkat 20 persen.']],
                    ],
                ]],
            ]),
        ]);

        $this->postJson('/chatbot/messages', [
            'message' => 'Bagaimana kondisi laba?',
            'ai_consent' => 'yes',
        ])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Asisten AI belum dapat memberikan jawaban yang tervalidasi. Periksa koneksi atau coba lagi.');

        $this->assertNull(session('chatbot.history'));
    }

    public function test_stock_simulation_uses_deterministic_calculations_without_an_api_key(): void
    {
        config()->set('chatbot.api_key', null);
        Http::fake();
        $this->saveBusinessProfile();

        $this->postJson('/chatbot/simulations', $this->simulationInput([
            'pack_size' => 6,
        ]))
            ->assertOk()
            ->assertJsonPath('simulation.reorder_point', 18)
            ->assertJsonPath('simulation.target_stock', 46)
            ->assertJsonPath('simulation.recommended_order_quantity', 30)
            ->assertJsonPath('simulation.estimated_cost', 450000)
            ->assertJsonPath('simulation.forecast_units_next_7_days', 28)
            ->assertJsonPath('simulation.regency_city', 'Kabupaten Jember')
            ->assertJsonPath('simulation.district', 'Sumbersari')
            ->assertJsonMissingPath('analysis');

        Http::assertNothingSent();
        $this->assertIsArray(session('chatbot.simulation'));
        $this->postJson('/chatbot/analysis', ['type' => 'simulation', 'ai_consent' => 'yes'])
            ->assertServiceUnavailable()
            ->assertJsonPath('message', 'Perhitungan tetap tersedia. Tambahkan GEMINI_API_KEY untuk mengaktifkan penjelasan AI.');
    }

    public function test_it_sends_only_the_calculated_summary_to_gemini_after_consent(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');

        Http::fake([
            '*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [['text' => 'Stok pengaman membantu menjaga ketersediaan selama pengiriman.']],
                        ],
                    ],
                ],
            ]),
        ]);

        $this->postJson('/chatbot/analysis', ['type' => 'simulation', 'ai_consent' => 'yes'])
            ->assertForbidden();

        $this->saveBusinessProfile();
        $this->postJson('/chatbot/simulations', $this->simulationInput())
            ->assertOk();

        $this->postJson('/chatbot/analysis', ['type' => 'simulation', 'ai_consent' => 'yes'])
            ->assertOk()
            ->assertJsonPath('analysis', 'Stok pengaman membantu menjaga ketersediaan selama pengiriman.');

        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'test-api-key')
            && data_get($request->data(), 'contents.0.parts.0.text') !== null
            && str_contains(data_get($request->data(), 'contents.0.parts.0.text'), '"reorder_point":18')
            && str_contains(data_get($request->data(), 'contents.0.parts.0.text'), '"district":"Sumbersari"'));
    }

    public function test_evaluation_requires_a_saved_decision_and_compares_actual_sales(): void
    {
        config()->set('chatbot.api_key', null);
        Http::fake();

        $this->postJson('/chatbot/evaluations', ['actual_sales' => 20])
            ->assertStatus(409);

        $this->saveBusinessProfile();
        $this->postJson('/chatbot/simulations', $this->simulationInput())
            ->assertOk();

        $this->postJson('/chatbot/decisions', ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('decision', 'approved');

        $this->postJson('/chatbot/evaluations', ['actual_sales' => 20])
            ->assertOk()
            ->assertJsonPath('evaluation.forecast_sales', 28)
            ->assertJsonPath('evaluation.actual_sales', 20)
            ->assertJsonPath('evaluation.variance_percentage', -28.57);

        $this->postJson('/chatbot/analysis', ['type' => 'evaluation', 'ai_consent' => 'yes'])
            ->assertServiceUnavailable();

        $this->postJson('/chatbot/decisions', ['decision' => 'rejected'])
            ->assertOk()
            ->assertJsonPath('decision', 'rejected');

        $this->postJson('/chatbot/reset', [])
            ->assertOk();
        $this->assertNull(session('chatbot.simulation'));
        $this->assertNull(session('chatbot.decision'));
    }

    public function test_simulation_requires_explicit_ai_consent(): void
    {
        Http::fake();
        $this->saveBusinessProfile();
        $input = $this->simulationInput();
        unset($input['ai_consent']);

        $this->postJson('/chatbot/simulations', $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ai_consent');

        Http::assertNothingSent();
        $this->assertNull(session('chatbot.simulation'));
    }

    /**
     * @return array<string, string|int>
     */
    private function simulationInput(array $overrides = []): array
    {
        return array_merge([
            'product' => 'Minyak goreng 1 liter',
            'unit' => 'pcs',
            'current_stock' => 18,
            'average_daily_sales' => 4,
            'lead_time_days' => 3,
            'safety_stock' => 6,
            'in_transit' => 0,
            'order_interval_days' => 7,
            'unit_purchase_price' => 15000,
            'pack_size' => 1,
            'ai_consent' => 'yes',
        ], $overrides);
    }

    private function saveBusinessProfile(): void
    {
        $this->post('/settings', [
            'name' => 'Warung Melati',
            'business_type' => 'Warung',
            'regency_city' => 'Kabupaten Jember',
            'district' => 'Sumbersari',
            'initial_capital' => 1000000,
            'overstock_days' => 30,
        ])
            ->assertRedirect(route('settings.index'))
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('businesses', ['user_id' => auth()->id()]);
        $this->actingAs(auth()->user()->fresh());
    }
}
