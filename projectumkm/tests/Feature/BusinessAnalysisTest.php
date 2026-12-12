<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Suggestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BusinessAnalysisTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Business $business;

    private Product $product;

    private string $referenceDate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->referenceDate = today()->toDateString();
        $this->user = User::factory()->create();
        $this->business = Business::factory()->for($this->user)->create();
        $this->product = Product::factory()->for($this->business)->create([
            'name' => 'Beras',
            'cost_price' => 100,
            'selling_price' => 150,
            'opening_stock' => 100,
            'prices_as_of' => $this->referenceDate,
        ]);
        $this->actingAs($this->user);
    }

    public function test_incomplete_data_requires_confirmation_before_calling_gemini(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake();

        $this->postJson(route('analysis.run'), $this->analysisInput())
            ->assertOk()
            ->assertJsonPath('needs_confirmation', true)
            ->assertJsonPath('analysis.quality.confidence', 'rendah')
            ->assertJsonPath('analysis.metrics.revenue', null)
            ->assertJsonPath('analysis.metrics.net_profit', null);

        Http::assertNothingSent();
        $this->assertDatabaseCount('suggestions', 0);
    }

    public function test_missing_business_records_remain_unknown_instead_of_becoming_zero(): void
    {
        config()->set('chatbot.api_key', null);
        Http::fake();
        $this->business->salesForecasts()->create([
            'product_id' => $this->product->id,
            'period_start' => $this->date(27),
            'period_end' => $this->date(0),
            'projected_units' => 10,
        ]);

        $this->postJson(route('analysis.run'), $this->analysisInput([
            'analysis_type' => 'stockout_lost_sales',
        ]))
            ->assertOk()
            ->assertJsonPath('analysis.metrics.average_daily_sales', null)
            ->assertJsonPath('analysis.metrics.recommended_order_quantity', null)
            ->assertJsonPath('analysis.scenarios.0.potential_lost_units', null);

        $this->postJson(route('analysis.run'), $this->analysisInput([
            'analysis_type' => 'expiry_overstock',
        ]))
            ->assertOk()
            ->assertJsonPath('analysis.metrics.at_risk_quantity', null)
            ->assertJsonPath('analysis.metrics.is_overstocked', null);

        $this->postJson(route('analysis.run'), $this->analysisInput([
            'analysis_type' => 'capital_status',
        ]))
            ->assertOk()
            ->assertJsonPath('analysis.metrics.paid_sales', null)
            ->assertJsonPath('analysis.metrics.cash_available', null);

        $this->postJson(route('analysis.run'), $this->analysisInput([
            'analysis_type' => 'forecast_variance',
        ]))
            ->assertOk()
            ->assertJsonPath('analysis.metrics.actual_units', null)
            ->assertJsonPath('analysis.metrics.difference_units', null);

        Http::assertNothingSent();
    }

    public function test_owner_can_continue_with_limited_data_after_reviewing_the_warning(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Catatan yang ada belum cukup untuk menyimpulkan pola usaha.']],
                    ],
                ]],
            ]),
        ]);

        $this->postJson(route('analysis.run'), $this->analysisInput([
            'continue_with_limited_data' => '1',
        ]))
            ->assertOk()
            ->assertJsonPath('needs_confirmation', false)
            ->assertJsonPath('analysis.confidence', 'rendah')
            ->assertJsonPath('suggestion.status', Suggestion::STATUS_PENDING);

        Http::assertSentCount(1);
        $this->assertDatabaseHas('suggestions', ['status' => Suggestion::STATUS_PENDING]);
    }

    public function test_confirmed_analysis_returns_backend_metrics_and_saves_only_a_pending_suggestion(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Catatan ini memberi gambaran awal tentang selisih penjualan dan biaya.']],
                    ],
                ]],
            ]),
        ]);

        $this->addSalesHistory();
        $this->assertDatabaseCount('sales_records', 28);
        $this->business->expenses()->create([
            'expense_on' => $this->date(0),
            'category' => 'Listrik',
            'amount' => 200,
        ]);

        $this->postJson(route('analysis.run'), $this->analysisInput())
            ->assertOk()
            ->assertJsonPath('needs_confirmation', false)
            ->assertJsonPath('analysis.metrics.revenue', 4200)
            ->assertJsonPath('analysis.metrics.cost_of_goods', 2800)
            ->assertJsonPath('analysis.metrics.gross_profit', 1400)
            ->assertJsonPath('analysis.metrics.net_profit', 1200)
            ->assertJsonPath('analysis.confidence', 'tinggi')
            ->assertJsonCount(7, 'analysis.steps')
            ->assertJsonCount(3, 'analysis.scenarios')
            ->assertJsonPath('suggestion.status', Suggestion::STATUS_PENDING);

        $this->assertDatabaseHas('suggestions', [
            'business_id' => $this->business->id,
            'status' => Suggestion::STATUS_PENDING,
        ]);
        Http::assertSent(fn (Request $request) => str_contains(
            data_get($request->data(), 'contents.0.parts.0.text'),
            '"gross_profit":1400'
        ));
    }

    public function test_numeric_ai_explanation_is_rejected_without_discarding_calculated_results(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Keuntungan bertambah 25 persen menurut catatan.']],
                    ],
                ]],
            ]),
        ]);

        $this->addSalesHistory();
        $this->business->expenses()->create([
            'expense_on' => $this->date(0),
            'category' => 'Listrik',
            'amount' => 200,
        ]);

        $this->postJson(route('analysis.run'), $this->analysisInput())
            ->assertOk()
            ->assertJsonPath('analysis.metrics.gross_profit', 1400)
            ->assertJsonPath('ai_error', 'Gemini belum dapat menjelaskan hasil. Hasil hitung tetap tersedia; coba lagi nanti.')
            ->assertJsonMissingPath('suggestion');

        $this->assertDatabaseCount('suggestions', 0);
    }

    public function test_suggestions_are_owned_and_decisions_cannot_be_reversed(): void
    {
        config()->set('chatbot.api_key', 'test-api-key');
        Http::fake([
            '*' => Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Tinjau kembali catatan biaya yang tersedia.']],
                    ],
                ]],
            ]),
        ]);

        $suggestion = $this->business->suggestions()->create([
            'analysis_type' => 'gross_net_profit',
            'status' => Suggestion::STATUS_PENDING,
            'body' => 'Tinjau biaya tercatat.',
            'result' => ['metrics' => []],
        ]);

        $this->postJson(route('suggestions.revise', $suggestion), [
            'user_note' => 'Periksa biaya listrik yang belum dicatat.',
            'ai_consent' => 'yes',
        ])
            ->assertOk()
            ->assertJsonPath('status', Suggestion::STATUS_PENDING)
            ->assertJsonPath('body', 'Tinjau kembali catatan biaya yang tersedia.');

        $this->postJson(route('suggestions.decide', $suggestion), ['decision' => 'approved'])
            ->assertOk()
            ->assertJsonPath('status', Suggestion::STATUS_APPROVED);

        $this->postJson(route('suggestions.decide', $suggestion), ['decision' => 'rejected'])
            ->assertStatus(409);

        $otherBusiness = Business::factory()->create();
        $otherSuggestion = $otherBusiness->suggestions()->create([
            'analysis_type' => 'gross_net_profit',
            'status' => Suggestion::STATUS_PENDING,
            'body' => 'Saran untuk akun lain.',
            'result' => ['metrics' => []],
        ]);

        $this->postJson(route('suggestions.decide', $otherSuggestion), ['decision' => 'approved'])
            ->assertNotFound();
    }

    /**
     * @return array<string, string|int>
     */
    private function analysisInput(array $overrides = []): array
    {
        return array_merge([
            'analysis_type' => 'gross_net_profit',
            'product_id' => $this->product->id,
            'from_date' => $this->date(27),
            'to_date' => $this->date(0),
            'ai_consent' => 'yes',
        ], $overrides);
    }

    private function addSalesHistory(): void
    {
        for ($daysAgo = 27; $daysAgo >= 0; $daysAgo--) {
            $this->business->salesRecords()->create([
                'product_id' => $this->product->id,
                'sold_on' => $this->date($daysAgo),
                'quantity' => 1,
                'unit_price' => 150,
                'unit_cost' => 100,
                'is_paid' => true,
            ]);
        }
    }

    private function date(int $daysAgo): string
    {
        return CarbonImmutable::parse($this->referenceDate)
            ->subDays($daysAgo)
            ->toDateString();
    }
}
