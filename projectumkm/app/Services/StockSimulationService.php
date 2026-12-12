<?php

namespace App\Services;

class StockSimulationService
{
    /**
     * @param  array{
     *     product: string,
     *     unit: string,
     *     regency_city: string,
     *     district: string,
     *     current_stock: numeric-string|int|float,
     *     average_daily_sales: numeric-string|int|float,
     *     lead_time_days: numeric-string|int,
     *     safety_stock: numeric-string|int|float,
     *     in_transit: numeric-string|int|float,
     *     order_interval_days: numeric-string|int,
     *     unit_purchase_price: numeric-string|int|float,
     *     pack_size: numeric-string|int
     * }  $input
     * @return array<string, int|float|string>
     */
    public function calculate(array $input): array
    {
        $dailySales = (float) $input['average_daily_sales'];
        $leadTime = (int) $input['lead_time_days'];
        $safetyStock = (float) $input['safety_stock'];
        $orderInterval = (int) $input['order_interval_days'];
        $currentStock = (float) $input['current_stock'];
        $inTransit = (float) $input['in_transit'];
        $packSize = (int) $input['pack_size'];

        $reorderPoint = ($dailySales * $leadTime) + $safetyStock;
        $targetStock = ($dailySales * ($leadTime + $orderInterval)) + $safetyStock;
        $unroundedOrderQuantity = max(0, $targetStock - $currentStock - $inTransit);
        $orderQuantity = $unroundedOrderQuantity > 0
            ? (int) ceil($unroundedOrderQuantity / $packSize) * $packSize
            : 0;
        $forecastUnits = $dailySales * 7;

        return [
            'product' => $input['product'],
            'unit' => $input['unit'],
            'regency_city' => $input['regency_city'],
            'district' => $input['district'],
            'current_stock' => round($currentStock, 2),
            'in_transit' => round($inTransit, 2),
            'average_daily_sales' => round($dailySales, 2),
            'reorder_point' => round($reorderPoint, 2),
            'target_stock' => round($targetStock, 2),
            'recommended_order_quantity' => $orderQuantity,
            'pack_size' => $packSize,
            'unit_purchase_price' => round((float) $input['unit_purchase_price'], 2),
            'estimated_cost' => round($orderQuantity * (float) $input['unit_purchase_price'], 2),
            'forecast_units_next_7_days' => round($forecastUnits, 2),
            'external_data_note' => 'Lokasi usaha diatur manual di Pengaturan. Data harga pasar dan BPS untuk wilayah ini belum terhubung.',
        ];
    }

    /**
     * @param  array<string, int|float|string>  $simulation
     * @return array<string, int|float|string>
     */
    public function evaluate(array $simulation, float $actualSales): array
    {
        $forecast = (float) $simulation['forecast_units_next_7_days'];
        $difference = $actualSales - $forecast;

        return [
            'product' => $simulation['product'],
            'unit' => $simulation['unit'],
            'regency_city' => $simulation['regency_city'],
            'district' => $simulation['district'],
            'period_days' => 7,
            'forecast_sales' => round($forecast, 2),
            'actual_sales' => round($actualSales, 2),
            'difference' => round($difference, 2),
            'variance_percentage' => $forecast > 0
                ? round(($difference / $forecast) * 100, 2)
                : 0,
        ];
    }
}
