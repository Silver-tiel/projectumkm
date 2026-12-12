<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use App\Models\SalesForecast;
use App\Models\SalesRecord;
use App\Models\StockCount;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

class BusinessAnalysisService
{
    /**
     * @return array<string, mixed>
     */
    public function analyze(
        Business $business,
        string $type,
        ?Product $product,
        string $fromDate,
        string $toDate
    ): array {
        $from = CarbonImmutable::parse($fromDate)->startOfDay();
        $to = CarbonImmutable::parse($toDate)->endOfDay();
        $sales = $this->salesInPeriod($business, $product, $from, $to);
        $quality = $this->checkQuality($business, $product, $sales, $from, $to);
        $missingData = [];

        $analysis = match ($type) {
            'gross_net_profit' => $this->profitability($business, $sales, $from, $to, $missingData),
            'stockout_lost_sales' => $this->stockout($product, $sales, $missingData),
            'stock_discrepancy' => $this->stockDiscrepancy($product, $missingData),
            'expiry_overstock' => $this->expiryAndOverstock($business, $product, $sales, $missingData),
            'capital_status' => $this->capitalStatus($business, $missingData),
            'forecast_variance' => $this->forecastVariance($business, $product, $sales, $from, $to, $missingData),
            default => throw new \InvalidArgumentException('Unsupported analysis type.'),
        };

        $labels = self::types();
        $label = $labels[$type];
        $result = [
            'type' => $type,
            'type_label' => $label,
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'as_of' => today()->toDateString(),
            'source' => 'Catatan usaha yang dimasukkan pemilik usaha',
            'quality' => $quality,
            'missing_data' => $missingData,
            'confidence' => $quality['confidence'],
            'method' => $analysis['method'],
            'metrics' => $analysis['metrics'],
            'scenarios' => $analysis['scenarios'],
            'scenario_note' => $analysis['scenario_note'],
            'sources' => $this->sources($business, $product, $sales, $type, $from, $to),
        ];
        $result['steps'] = $this->steps($result);

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            'gross_net_profit' => 'Laba kotor dan laba bersih',
            'stockout_lost_sales' => 'Stok habis dan penjualan yang berisiko hilang',
            'stock_discrepancy' => 'Selisih stok yang belum terjelaskan',
            'expiry_overstock' => 'Risiko kedaluwarsa atau stok menumpuk',
            'capital_status' => 'Kas dan modal yang tertahan di stok',
            'forecast_variance' => 'Proyeksi dibanding realisasi',
        ];
    }

    /**
     * @return Collection<int, SalesRecord>
     */
    private function salesInPeriod(
        Business $business,
        ?Product $product,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): Collection {
        return $business->salesRecords()
            ->when($product, fn ($query) => $query->where('product_id', $product->id))
            ->whereDate('sold_on', '>=', $from->toDateString())
            ->whereDate('sold_on', '<=', $to->toDateString())
            ->orderBy('sold_on')
            ->get();
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @return array<string, mixed>
     */
    private function checkQuality(
        Business $business,
        ?Product $product,
        Collection $sales,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $recordedDays = $sales->pluck('sold_on')->map(fn ($date) => $date->toDateString())->unique()->count();
        $periodDays = $from->startOfDay()->diffInDays($to->startOfDay()) + 1;
        $missingDays = max(0, $periodDays - $recordedDays);
        $warnings = [];
        $minimumDays = (int) config('analysis.minimum_sales_days', 14);
        $calibrationDays = (int) config('analysis.calibration_sales_days', 28);
        $products = $product ? collect([$product]) : $business->products()->get();

        if ($recordedDays === 0) {
            $warnings[] = 'Belum ada catatan penjualan pada periode yang dipilih.';
        } elseif ($recordedDays < $minimumDays) {
            $warnings[] = "Catatan penjualan baru tersedia pada {$recordedDays} hari; dibutuhkan setidaknya {$minimumDays} hari untuk dasar perhitungan yang lebih kuat.";
        }

        if ($missingDays > 0 && $recordedDays > 0) {
            $warnings[] = "Ada {$missingDays} hari tanpa catatan penjualan; hari tersebut tidak dianggap sebagai penjualan nol.";
        }

        foreach ($products as $item) {
            $priceAge = $item->prices_as_of->startOfDay()->diffInDays(today(), false);
            if ($priceAge > (int) config('analysis.stale_price_days', 1)) {
                $warnings[] = "Harga {$item->name} terakhir diperbarui pada {$item->prices_as_of->toDateString()}.";
            }

            if ($this->expectedStock($item, today()) < 0) {
                $warnings[] = "Catatan transaksi menunjukkan stok negatif untuk {$item->name}.";
            }
        }

        if ($this->hasSimilarProductNames($products)) {
            $warnings[] = 'Ada nama barang yang mirip dan perlu diperiksa apakah merupakan barang yang sama.';
        }

        if ($this->hasUnusualSalesSpike($sales)) {
            $warnings[] = 'Ada lonjakan penjualan yang jauh di atas rata-rata catatan periode ini.';
        }

        $status = $recordedDays === 0
            ? 'Belum cukup'
            : ($recordedDays < $minimumDays || $warnings !== [] ? 'Cukup dengan catatan' : 'Cukup');
        $confidence = $recordedDays >= $calibrationDays && $warnings === []
            ? 'tinggi'
            : ($recordedDays >= $minimumDays ? 'sedang' : 'rendah');

        return [
            'status' => $status,
            'recorded_sales_days' => $recordedDays,
            'period_days' => $periodDays,
            'missing_sales_days' => $missingDays,
            'warnings' => $warnings,
            'confidence' => $confidence,
        ];
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @param  array<int, string>  $missingData
     * @return array<string, mixed>
     */
    private function profitability(
        Business $business,
        Collection $sales,
        CarbonImmutable $from,
        CarbonImmutable $to,
        array &$missingData
    ): array {
        if ($sales->isEmpty()) {
            $missingData[] = 'Catatan penjualan pada periode ini.';
        }

        $revenue = $sales->isEmpty()
            ? null
            : $sales->sum(fn (SalesRecord $sale) => (float) $sale->quantity * (float) $sale->unit_price);
        $costOfGoods = $sales->isEmpty()
            ? null
            : $sales->sum(fn (SalesRecord $sale) => (float) $sale->quantity * (float) $sale->unit_cost);
        $expenseRecords = $business->expenses()
            ->whereDate('expense_on', '>=', $from->toDateString())
            ->whereDate('expense_on', '<=', $to->toDateString())
            ->get();
        $expenses = $expenseRecords->isEmpty() ? null : (float) $expenseRecords->sum('amount');
        $grossProfit = $revenue === null || $costOfGoods === null
            ? null
            : $revenue - $costOfGoods;
        if ($expenseRecords->isEmpty()) {
            $missingData[] = 'Catatan biaya operasional pada periode ini.';
        }
        $netProfit = $grossProfit === null || $expenses === null
            ? null
            : $grossProfit - $expenses;
        $scenarios = [];

        foreach ($this->scenarioFactors() as $scenario) {
            $scenarioRevenue = $revenue === null ? null : $revenue * $scenario['factor'];
            $scenarioGross = $grossProfit === null ? null : $grossProfit * $scenario['factor'];
            $scenarios[] = [
                'label' => $scenario['label'],
                'assumption' => $this->factorAssumption($scenario['factor']),
                'revenue' => $scenarioRevenue === null ? null : round($scenarioRevenue, 2),
                'gross_profit' => $scenarioGross === null ? null : round($scenarioGross, 2),
                'net_profit' => $scenarioGross === null || $expenses === null
                    ? null
                    : round($scenarioGross - $expenses, 2),
            ];
        }

        return [
            'method' => 'Laba kotor = omzet tercatat dikurangi harga pokok barang terjual. Perkiraan laba bersih = laba kotor dikurangi biaya operasional tercatat.',
            'metrics' => [
                'revenue' => $revenue === null ? null : round($revenue, 2),
                'cost_of_goods' => $costOfGoods === null ? null : round($costOfGoods, 2),
                'gross_profit' => $grossProfit === null ? null : round($grossProfit, 2),
                'operating_expenses' => $expenses === null ? null : round($expenses, 2),
                'net_profit' => $netProfit === null ? null : round($netProfit, 2),
            ],
            'scenarios' => $scenarios,
            'scenario_note' => 'Skenario mengubah volume penjualan sesuai faktor asumsi; biaya operasional dianggap tetap.',
        ];
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @param  array<int, string>  $missingData
     * @return array<string, mixed>
     */
    private function stockout(?Product $product, Collection $sales, array &$missingData): array
    {
        if ($product === null) {
            $missingData[] = 'Pilih barang yang akan dianalisis.';

            return $this->emptyAnalysis('Perkiraan hari stok cukup dibagi rata-rata penjualan per hari.');
        }

        $averageDailySales = $this->averageDailySales($sales);
        if ($sales->isEmpty() || $averageDailySales <= 0) {
            $missingData[] = 'Catatan penjualan harian barang pada periode yang dipilih.';
        }
        $demandEstimateAvailable = $averageDailySales > 0;

        $currentStock = $this->currentStock($product);
        $transitQuantity = (float) $product->in_transit_quantity;
        $replenishmentDays = $transitQuantity > 0
            ? (int) ($product->in_transit_days ?? $product->lead_time_days)
            : $product->lead_time_days;
        $scenarios = [];
        $realisticOrder = null;
        $realisticReorderPoint = null;

        foreach ($this->scenarioFactors() as $scenario) {
            $dailySales = $demandEstimateAvailable
                ? $averageDailySales * $scenario['factor']
                : null;
            $daysUntilStockout = $dailySales !== null && $dailySales > 0
                ? $currentStock / $dailySales
                : null;
            $lostDays = $daysUntilStockout === null
                ? null
                : max(0, $replenishmentDays - $daysUntilStockout);
            $lostUnits = $lostDays === null || $dailySales === null
                ? null
                : $lostDays * $dailySales;
            $reorderPoint = $dailySales === null
                ? null
                : ($dailySales * $product->lead_time_days) + (float) $product->safety_stock;
            $targetStock = $dailySales === null
                ? null
                : ($dailySales * ($product->lead_time_days + $product->order_interval_days))
                    + (float) $product->safety_stock;
            $needed = $targetStock === null
                ? null
                : max(0, $targetStock - $currentStock - $transitQuantity);
            $orderQuantity = $needed === null
                ? null
                : ($needed > 0
                    ? ceil($needed / (float) $product->pack_size) * (float) $product->pack_size
                    : 0);

            if ($scenario['key'] === 'realistis') {
                $realisticOrder = $orderQuantity;
                $realisticReorderPoint = $reorderPoint;
            }

            $scenarios[] = [
                'label' => $scenario['label'],
                'assumption' => $this->factorAssumption($scenario['factor']),
                'average_daily_sales' => $dailySales === null ? null : round($dailySales, 3),
                'days_until_stockout' => $daysUntilStockout === null ? null : round($daysUntilStockout, 2),
                'potential_lost_days' => $lostDays === null ? null : round($lostDays, 2),
                'potential_lost_units' => $lostUnits === null ? null : round($lostUnits, 2),
                'potential_lost_revenue' => $lostUnits === null
                    ? null
                    : round($lostUnits * (float) $product->selling_price, 2),
                'reorder_point' => $reorderPoint === null ? null : round($reorderPoint, 2),
                'recommended_order_quantity' => $orderQuantity === null ? null : round($orderQuantity, 3),
                'estimated_cost' => $orderQuantity === null
                    ? null
                    : round($orderQuantity * (float) $product->cost_price, 2),
            ];
        }

        return [
            'method' => 'Hari stok cukup dihitung dari stok tersedia dibagi rata-rata penjualan per hari. Barang dalam pengiriman diperhitungkan sebelum memperkirakan kekosongan.',
            'metrics' => [
                'product' => $product->name,
                'current_stock' => round($currentStock, 3),
                'in_transit_quantity' => round($transitQuantity, 3),
                'average_daily_sales' => $demandEstimateAvailable ? round($averageDailySales, 3) : null,
                'replenishment_days' => $replenishmentDays,
                'reorder_point' => $realisticReorderPoint === null ? null : round($realisticReorderPoint, 2),
                'recommended_order_quantity' => $realisticOrder === null ? null : round($realisticOrder, 3),
                'estimated_order_cost' => $realisticOrder === null
                    ? null
                    : round($realisticOrder * (float) $product->cost_price, 2),
            ],
            'scenarios' => $scenarios,
            'scenario_note' => 'Skenario mengubah rata-rata penjualan ±20% sebagai asumsi, bukan ramalan pasti.',
        ];
    }

    /**
     * @param  array<int, string>  $missingData
     * @return array<string, mixed>
     */
    private function stockDiscrepancy(?Product $product, array &$missingData): array
    {
        if ($product === null) {
            $missingData[] = 'Pilih barang yang akan dianalisis.';

            return $this->emptyAnalysis('Stok seharusnya dibandingkan dengan hasil hitung fisik terbaru.');
        }

        $count = $product->stockCounts()->latest('counted_on')->first();
        if (! $count instanceof StockCount) {
            $missingData[] = 'Hasil hitung fisik terbaru untuk barang ini.';

            return $this->emptyAnalysis('Stok seharusnya dibandingkan dengan hasil hitung fisik terbaru.');
        }

        $expected = $this->expectedStock($product, $count->counted_on);
        $physical = (float) $count->quantity;
        $difference = $expected - $physical;

        return [
            'method' => 'Stok seharusnya = stok awal + pembelian + koreksi tercatat − penjualan. Selisih dibandingkan dengan jumlah hitung fisik.',
            'metrics' => [
                'product' => $product->name,
                'counted_on' => $count->counted_on->toDateString(),
                'expected_stock' => round($expected, 3),
                'physical_stock' => round($physical, 3),
                'unexplained_difference' => round($difference, 3),
                'difference_value' => round(abs($difference) * (float) $product->cost_price, 2),
                'neutral_note' => 'Selisih yang belum terjelaskan. Periksa kembali catatan penjualan, pembelian, satuan, barang rusak, dan hitung fisik.',
            ],
            'scenarios' => [],
            'scenario_note' => 'Skenario tidak diterapkan pada selisih hitung fisik karena ini adalah perbandingan catatan dan jumlah yang diamati.',
        ];
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @param  array<int, string>  $missingData
     * @return array<string, mixed>
     */
    private function expiryAndOverstock(
        Business $business,
        ?Product $product,
        Collection $sales,
        array &$missingData
    ): array {
        if ($product === null) {
            $missingData[] = 'Pilih barang yang akan dianalisis.';

            return $this->emptyAnalysis('Jumlah barang per batch dibandingkan dengan umur simpan dan penjualan harian.');
        }

        $batches = $product->inventoryBatches()->orderBy('expires_on')->get();
        if ($batches->isEmpty()) {
            $missingData[] = 'Catatan batch dan tanggal kedaluwarsa barang ini.';
        }

        $averageDailySales = $this->averageDailySales($sales);
        if ($averageDailySales <= 0) {
            $missingData[] = 'Catatan penjualan harian untuk memperkirakan waktu barang terjual.';
        }

        $riskEstimateAvailable = $batches->isNotEmpty() && $averageDailySales > 0;
        $atRiskQuantity = $riskEstimateAvailable ? 0.0 : null;
        $atRiskValue = $riskEstimateAvailable ? 0.0 : null;
        $batchRisks = [];

        foreach ($batches as $batch) {
            $daysUntilExpiry = today()->diffInDays($batch->expires_on, false);
            $daysToSell = $averageDailySales > 0
                ? (float) $batch->quantity / $averageDailySales
                : null;
            $atRisk = $daysUntilExpiry < 0
                ? true
                : ($daysToSell === null ? null : $daysToSell > $daysUntilExpiry);

            if ($riskEstimateAvailable && $atRisk) {
                $atRiskQuantity += (float) $batch->quantity;
                $atRiskValue += (float) $batch->quantity * (float) $product->cost_price;
            }

            $batchRisks[] = [
                'batch_code' => $batch->batch_code,
                'quantity' => (float) $batch->quantity,
                'expires_on' => $batch->expires_on->toDateString(),
                'days_until_expiry' => $daysUntilExpiry,
                'estimated_days_to_sell' => $daysToSell === null ? null : round($daysToSell, 2),
                'at_risk' => $atRisk,
            ];
        }

        $currentStock = $this->currentStock($product);
        $daysOfStock = $averageDailySales > 0 ? $currentStock / $averageDailySales : null;
        $scenarios = [];

        foreach ($this->scenarioFactors() as $scenario) {
            $dailySales = $averageDailySales * $scenario['factor'];
            $scenarios[] = [
                'label' => $scenario['label'],
                'assumption' => $this->factorAssumption($scenario['factor']),
                'days_of_stock' => $dailySales > 0 ? round($currentStock / $dailySales, 2) : null,
            ];
        }

        return [
            'method' => 'Risiko kedaluwarsa muncul jika perkiraan waktu barang terjual lebih lama daripada waktu menuju tanggal kedaluwarsa. Stok menumpuk dibandingkan dengan ambang usaha.',
            'metrics' => [
                'product' => $product->name,
                'at_risk_quantity' => $atRiskQuantity === null ? null : round($atRiskQuantity, 3),
                'at_risk_value' => $atRiskValue === null ? null : round($atRiskValue, 2),
                'batch_risks' => $batchRisks,
                'current_stock' => round($currentStock, 3),
                'days_of_stock' => $daysOfStock === null ? null : round($daysOfStock, 2),
                'overstock_threshold_days' => $business->overstock_days,
                'is_overstocked' => $daysOfStock === null
                    ? null
                    : $daysOfStock > $business->overstock_days,
                'suggested_options' => ['Tinjau promo', 'Tahan pembelian berikutnya', 'Tanyakan opsi pengembalian kepada pemasok'],
            ],
            'scenarios' => $scenarios,
            'scenario_note' => 'Perkiraan hari stok menggunakan tiga tingkat penjualan dengan perubahan ±20%.',
        ];
    }

    /**
     * @param  array<int, string>  $missingData
     * @return array<string, mixed>
     */
    private function capitalStatus(Business $business, array &$missingData): array
    {
        $salesRecords = $business->salesRecords()->get();
        $purchaseRecords = $business->stockMovements()->where('movement_type', 'purchase')->get();
        $expenseRecords = $business->expenses()->get();
        $contributionRecords = $business->capitalEntries()->where('entry_type', 'contribution')->get();
        $withdrawalRecords = $business->capitalEntries()->where('entry_type', 'withdrawal')->get();
        $products = $business->products()->get();

        if ($salesRecords->isEmpty()) {
            $missingData[] = 'Catatan penjualan dan status pembayarannya.';
        }
        if ($purchaseRecords->isEmpty()) {
            $missingData[] = 'Catatan pembelian stok dan jumlah yang sudah dibayar.';
        }
        if ($expenseRecords->isEmpty()) {
            $missingData[] = 'Catatan biaya operasional.';
        }
        if ($contributionRecords->isEmpty()) {
            $missingData[] = 'Catatan tambahan modal.';
        }
        if ($withdrawalRecords->isEmpty()) {
            $missingData[] = 'Catatan penarikan modal.';
        }
        if ($products->isEmpty()) {
            $missingData[] = 'Daftar barang untuk memperkirakan modal yang tertahan di stok.';
        }

        $paidSales = $salesRecords->isEmpty()
            ? null
            : (float) $salesRecords->where('is_paid', true)
                ->sum(fn (SalesRecord $sale) => (float) $sale->quantity * (float) $sale->unit_price);
        $paidPurchases = $purchaseRecords->isEmpty()
            ? null
            : (float) $purchaseRecords->sum('amount_paid');
        $expenses = $expenseRecords->isEmpty() ? null : (float) $expenseRecords->sum('amount');
        $contributions = $contributionRecords->isEmpty()
            ? null
            : (float) $contributionRecords->sum('amount');
        $withdrawals = $withdrawalRecords->isEmpty()
            ? null
            : (float) $withdrawalRecords->sum('amount');
        $inventoryValue = $products->isEmpty() ? null : 0.0;
        $stockWarnings = [];

        foreach ($products as $product) {
            $stock = $this->currentStock($product);
            if ($stock < 0) {
                $stockWarnings[] = "Catatan menunjukkan stok negatif untuk {$product->name}.";
            }
            $inventoryValue += max(0, $stock) * (float) $product->cost_price;
        }

        $cashAvailable = $paidSales === null
            || $paidPurchases === null
            || $expenses === null
            || $contributions === null
            || $withdrawals === null
            ? null
            : (float) $business->initial_capital
                + $contributions
                - $withdrawals
                + $paidSales
                - $paidPurchases
                - $expenses;

        if ($stockWarnings !== []) {
            $missingData = array_merge($missingData, $stockWarnings);
        }

        return [
            'method' => 'Kas tersedia = modal awal + tambahan modal − penarikan + penjualan yang sudah dibayar − pembelian yang dibayar − biaya tercatat. Nilai stok dihitung terpisah.',
            'metrics' => [
                'initial_capital' => round((float) $business->initial_capital, 2),
                'paid_sales' => $paidSales === null ? null : round($paidSales, 2),
                'paid_purchases' => $paidPurchases === null ? null : round($paidPurchases, 2),
                'operating_expenses' => $expenses === null ? null : round($expenses, 2),
                'capital_contributions' => $contributions === null ? null : round($contributions, 2),
                'capital_withdrawals' => $withdrawals === null ? null : round($withdrawals, 2),
                'cash_available' => $cashAvailable === null ? null : round($cashAvailable, 2),
                'capital_tied_in_stock' => $inventoryValue === null ? null : round($inventoryValue, 2),
            ],
            'scenarios' => [],
            'scenario_note' => 'Kas dan nilai stok merupakan posisi dari catatan yang tersimpan, bukan ramalan.',
        ];
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @param  array<int, string>  $missingData
     * @return array<string, mixed>
     */
    private function forecastVariance(
        Business $business,
        ?Product $product,
        Collection $sales,
        CarbonImmutable $from,
        CarbonImmutable $to,
        array &$missingData
    ): array {
        if ($product === null) {
            $missingData[] = 'Pilih barang yang proyeksinya akan dibandingkan.';

            return $this->emptyAnalysis('Jumlah penjualan aktual dibandingkan dengan proyeksi yang tersimpan.');
        }

        $forecast = $business->salesForecasts()
            ->where('product_id', $product->id)
            ->whereDate('period_start', $from->toDateString())
            ->whereDate('period_end', $to->toDateString())
            ->first();

        if (! $forecast instanceof SalesForecast) {
            $missingData[] = 'Proyeksi penjualan barang untuk periode yang sama.';

            return $this->emptyAnalysis('Jumlah penjualan aktual dibandingkan dengan proyeksi yang tersimpan.');
        }

        $actual = $sales->isEmpty() ? null : (float) $sales->sum('quantity');
        $projected = (float) $forecast->projected_units;
        $difference = $actual === null ? null : $actual - $projected;
        $variance = $projected > 0 && $difference !== null
            ? ($difference / $projected) * 100
            : null;
        $absoluteVariance = $variance === null ? null : abs($variance);
        $attention = (float) config('analysis.variance_attention_percentage', 10);
        $high = (float) config('analysis.variance_high_percentage', 25);
        $band = $actual === null
            ? 'Belum dapat dihitung karena belum ada catatan penjualan aktual.'
            : ($absoluteVariance === null
                ? 'Tidak dapat dihitung karena proyeksi bernilai nol.'
                : ($absoluteVariance <= $attention
                    ? 'Sesuai'
                    : ($absoluteVariance <= $high ? 'Perlu perhatian' : 'Menyimpang')));
        $salesDays = $sales->pluck('sold_on')->map(fn ($date) => $date->toDateString())->unique()->count();

        if ($sales->isEmpty()) {
            $missingData[] = 'Catatan penjualan aktual untuk periode proyeksi ini.';
        }
        if ($salesDays < (int) config('analysis.calibration_sales_days', 28)) {
            $missingData[] = 'Riwayat penjualan 4 minggu untuk menyimpulkan pola; hasil saat ini hanya gambaran awal.';
        }

        $scenarios = [];
        foreach ($this->scenarioFactors() as $scenario) {
            $scenarioProjection = $projected * $scenario['factor'];
            $scenarios[] = [
                'label' => $scenario['label'],
                'assumption' => $this->factorAssumption($scenario['factor']),
                'projected_units' => round($scenarioProjection, 3),
                'actual_units' => $actual === null ? null : round($actual, 3),
                'difference_percentage' => $scenarioProjection > 0 && $actual !== null
                    ? round((($actual - $scenarioProjection) / $scenarioProjection) * 100, 2)
                    : null,
            ];
        }

        return [
            'method' => 'Selisih persentase = (realisasi − proyeksi) ÷ proyeksi × 100. Proyeksi nol tidak menghasilkan persentase.',
            'metrics' => [
                'product' => $product->name,
                'projected_units' => round($projected, 3),
                'actual_units' => $actual === null ? null : round($actual, 3),
                'difference_units' => $difference === null ? null : round($difference, 3),
                'difference_percentage' => $variance === null ? null : round($variance, 2),
                'variance_band' => $band,
                'recorded_sales_days' => $salesDays,
                'calibration_ready' => $salesDays >= (int) config('analysis.calibration_sales_days', 28),
            ],
            'scenarios' => $scenarios,
            'scenario_note' => 'Skenario membandingkan realisasi dengan proyeksi yang diubah ±20% sebagai asumsi; proyeksi tersimpan tetap ditampilkan terpisah.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyAnalysis(string $method): array
    {
        return [
            'method' => $method,
            'metrics' => [],
            'scenarios' => [],
            'scenario_note' => 'Skenario belum tersedia karena data pendukung belum lengkap.',
        ];
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     */
    private function averageDailySales(Collection $sales): float
    {
        $days = $sales->pluck('sold_on')->map(fn ($date) => $date->toDateString())->unique()->count();

        return $days > 0 ? (float) $sales->sum('quantity') / $days : 0;
    }

    private function expectedStock(Product $product, CarbonInterface|string $date): float
    {
        $date = $date instanceof CarbonImmutable ? $date->toDateString() : $date;
        $movements = $product->stockMovements()->whereDate('occurred_on', '<=', $date)->get();
        $sales = (float) $product->salesRecords()->whereDate('sold_on', '<=', $date)->sum('quantity');
        $purchases = (float) $movements
            ->where('movement_type', 'purchase')
            ->sum(fn ($movement) => (float) $movement->quantity);
        $adjustments = (float) $movements
            ->where('movement_type', 'adjustment')
            ->sum(fn ($movement) => (float) $movement->quantity);

        return (float) $product->opening_stock + $purchases + $adjustments - $sales;
    }

    private function currentStock(Product $product): float
    {
        $latestCount = $product->stockCounts()->latest('counted_on')->first();

        if (! $latestCount instanceof StockCount) {
            return $this->expectedStock($product, today());
        }

        $countDate = $latestCount->counted_on->toDateString();
        $movements = $product->stockMovements()->whereDate('occurred_on', '>', $countDate)->get();
        $sales = (float) $product->salesRecords()->whereDate('sold_on', '>', $countDate)->sum('quantity');
        $purchases = (float) $movements
            ->where('movement_type', 'purchase')
            ->sum(fn ($movement) => (float) $movement->quantity);
        $adjustments = (float) $movements
            ->where('movement_type', 'adjustment')
            ->sum(fn ($movement) => (float) $movement->quantity);

        return (float) $latestCount->quantity + $purchases + $adjustments - $sales;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Product>  $products
     */
    private function hasSimilarProductNames(\Illuminate\Support\Collection $products): bool
    {
        $names = $products->pluck('name')->map(fn (string $name) => mb_strtolower(trim($name)))->values();

        for ($left = 0; $left < $names->count(); $left++) {
            for ($right = $left + 1; $right < $names->count(); $right++) {
                similar_text($names[$left], $names[$right], $similarity);
                if ($similarity >= 90 && min(mb_strlen($names[$left]), mb_strlen($names[$right])) >= 4) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     */
    private function hasUnusualSalesSpike(Collection $sales): bool
    {
        $daily = $sales->groupBy(fn (SalesRecord $sale) => $sale->sold_on->toDateString())
            ->map(fn ($records) => (float) $records->sum('quantity'))
            ->values();

        if ($daily->count() < 3) {
            return false;
        }

        $average = $daily->avg();

        return $average > 0 && $daily->contains(fn (float $quantity) => $quantity > ($average * 3));
    }

    /**
     * @param  Collection<int, SalesRecord>  $sales
     * @return array<int, array<string, string>>
     */
    private function sources(
        Business $business,
        ?Product $product,
        Collection $sales,
        string $type,
        CarbonImmutable $from,
        CarbonImmutable $to
    ): array {
        $sources = [];
        if ($type === 'stock_discrepancy' && $product instanceof Product) {
            $countDate = $product->stockCounts()->max('counted_on');
            $this->addSourceDate($sources, 'Hitung fisik stok', $countDate);
            if ($countDate !== null) {
                $this->addSourceDate(
                    $sources,
                    'Catatan penjualan hingga hitung fisik',
                    $product->salesRecords()->whereDate('sold_on', '<=', $countDate)->max('sold_on')
                );
                $this->addSourceDate(
                    $sources,
                    'Catatan pembelian dan koreksi hingga hitung fisik',
                    $product->stockMovements()->whereDate('occurred_on', '<=', $countDate)->max('occurred_on')
                );
            }
            $this->addSourceDate($sources, 'Harga barang: input pemilik usaha', $product->prices_as_of);
            $this->addSourceDate(
                $sources,
                'Catatan penjualan untuk posisi stok saat ini',
                $product->salesRecords()->max('sold_on')
            );
        } elseif ($type === 'capital_status') {
            $this->addSourceDate(
                $sources,
                'Catatan penjualan yang sudah dibayar',
                $business->salesRecords()->where('is_paid', true)->max('sold_on')
            );
            $this->addSourceDate(
                $sources,
                'Catatan penjualan untuk posisi persediaan',
                $business->salesRecords()->max('sold_on')
            );
            $this->addSourceDate(
                $sources,
                'Catatan pembelian yang sudah dibayar',
                $business->stockMovements()->where('movement_type', 'purchase')->max('occurred_on')
            );
            $this->addSourceDate(
                $sources,
                'Hitung fisik stok',
                $business->stockCounts()->max('counted_on')
            );
            $this->addSourceDate($sources, 'Profil usaha: modal awal', $business->created_at);
        } else {
            $this->addSourceDate($sources, 'Catatan penjualan', $sales->max('sold_on'));
        }

        if ($type === 'gross_net_profit') {
            $expenseDate = $business->expenses()
                ->whereDate('expense_on', '>=', $from->toDateString())
                ->whereDate('expense_on', '<=', $to->toDateString())
                ->max('expense_on');
            $this->addSourceDate($sources, 'Catatan biaya pada periode analisis', $expenseDate);
        }

        if ($type === 'stockout_lost_sales' && $product instanceof Product) {
            $this->addSourceDate($sources, 'Harga barang: input pemilik usaha', $product->prices_as_of);
            $this->addSourceDate(
                $sources,
                'Catatan penjualan untuk posisi stok saat ini',
                $product->salesRecords()->max('sold_on')
            );
            $this->addSourceDate(
                $sources,
                'Hitung fisik stok',
                $product->stockCounts()->max('counted_on')
            );
            $this->addSourceDate(
                $sources,
                'Catatan pembelian dan koreksi stok',
                $product->stockMovements()->max('occurred_on')
            );
        }

        if ($type === 'expiry_overstock' && $product instanceof Product) {
            $this->addSourceDate(
                $sources,
                'Tanggal kedaluwarsa batch',
                $product->inventoryBatches()->max('expires_on')
            );
            $this->addSourceDate($sources, 'Harga barang: input pemilik usaha', $product->prices_as_of);
            $this->addSourceDate(
                $sources,
                'Hitung fisik stok',
                $product->stockCounts()->max('counted_on')
            );
            $this->addSourceDate(
                $sources,
                'Catatan pembelian dan koreksi stok',
                $product->stockMovements()->max('occurred_on')
            );
        }

        if ($type === 'capital_status') {
            $this->addSourceDate(
                $sources,
                'Catatan perubahan modal',
                $business->capitalEntries()->max('occurred_on')
            );
            $this->addSourceDate(
                $sources,
                'Catatan biaya operasional',
                $business->expenses()->max('expense_on')
            );
            $this->addSourceDate(
                $sources,
                'Perubahan stok untuk posisi persediaan',
                $business->stockMovements()->max('occurred_on')
            );
            $this->addSourceDate($sources, 'Catatan tambahan modal dan penarikan', $business->capitalEntries()->max('occurred_on'));
            $this->addSourceDate(
                $sources,
                'Harga barang: input pemilik usaha',
                $business->products()->max('prices_as_of')
            );
        }

        if ($type === 'forecast_variance' && $product instanceof Product) {
            $forecastDate = $business->salesForecasts()
                ->where('product_id', $product->id)
                ->whereDate('period_start', $from->toDateString())
                ->whereDate('period_end', $to->toDateString())
                ->max('period_end');
            $this->addSourceDate($sources, 'Proyeksi penjualan yang disimpan', $forecastDate);
        }

        return $sources;
    }

    /**
     * @param  array<int, array{name: string, date: string}>  $sources
     */
    private function addSourceDate(array &$sources, string $name, CarbonInterface|string|null $date): void
    {
        if ($date === null) {
            return;
        }

        $sources[] = [
            'name' => $name,
            'date' => $date instanceof CarbonInterface
                ? $date->toDateString()
                : CarbonImmutable::parse($date)->toDateString(),
        ];
    }

    /**
     * @return array<int, array{key: string, label: string, factor: float}>
     */
    private function scenarioFactors(): array
    {
        return config('analysis.scenario_factors', []);
    }

    private function factorAssumption(float $factor): string
    {
        $percentage = round(abs(1 - $factor) * 100);

        return $factor === 1.0
            ? 'Menggunakan rata-rata catatan.'
            : ($factor < 1 ? "Penjualan {$percentage}% lebih rendah (asumsi)." : "Penjualan {$percentage}% lebih tinggi (asumsi).");
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<int, array{title: string, note: string}>
     */
    private function steps(array $result): array
    {
        $quality = $result['quality'];
        $warnings = $quality['warnings'] === []
            ? 'Tidak ada catatan kualitas utama.'
            : implode(' ', $quality['warnings']);
        $scenarioCount = count($result['scenarios']);
        $scenarioNote = $scenarioCount === 3
            ? 'Tiga skenario dihitung oleh backend dan diberi label asumsi.'
            : 'Skenario tidak diterapkan pada hasil faktual ini.';
        $missing = $result['missing_data'] === []
            ? 'Data yang diperlukan tersedia.'
            : 'Data yang belum tersedia: '.implode(' ', $result['missing_data']);

        return [
            ['title' => 'Memahami konteks', 'note' => $result['type_label'].' untuk periode '.$result['period']['from'].' sampai '.$result['period']['to'].'.'],
            ['title' => 'Memeriksa kualitas data', 'note' => 'Status '.$quality['status'].'; catatan penjualan tersedia pada '.$quality['recorded_sales_days'].' hari. '.$warnings],
            ['title' => 'Mengumpulkan data pendukung', 'note' => 'Menggunakan catatan pemilik usaha dan tanggal sumber yang ditampilkan di hasil. Data harga pasar/BPS eksternal belum terhubung.'],
            ['title' => 'Memilih metode', 'note' => $result['method']],
            ['title' => 'Menjalankan perhitungan', 'note' => $missing.' '.$scenarioNote],
            ['title' => 'Memeriksa hasil', 'note' => 'Angka hasil berasal dari perhitungan backend. Keyakinan '.$result['confidence'].'.'],
            ['title' => 'Kesimpulan dan persetujuan', 'note' => 'Saran hanya disimpan dengan status menunggu. Keputusan tetap pada pemilik usaha.'],
        ];
    }
}
