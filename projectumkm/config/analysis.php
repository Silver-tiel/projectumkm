<?php

return [
    'minimum_sales_days' => 14,
    'calibration_sales_days' => 28,
    'stale_price_days' => 1,
    'scenario_factors' => [
        ['key' => 'pesimis', 'label' => 'Pesimis', 'factor' => 0.8],
        ['key' => 'realistis', 'label' => 'Realistis', 'factor' => 1.0],
        ['key' => 'optimistis', 'label' => 'Optimistis', 'factor' => 1.2],
    ],
    'variance_attention_percentage' => 10,
    'variance_high_percentage' => 25,
];
