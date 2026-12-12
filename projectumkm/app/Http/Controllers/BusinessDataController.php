<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BusinessDataController extends Controller
{
    public function settings(Request $request): View
    {
        return view('settings.index', [
            'business' => $this->user($request)->business,
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'business_type' => ['required', 'string', 'max:80'],
            'regency_city' => ['required', 'string', 'max:80'],
            'district' => ['required', 'string', 'max:80'],
            'competitive_advantage' => ['nullable', 'string', 'max:255'],
            'buyer_type' => ['nullable', 'string', 'max:120'],
            'initial_capital' => ['required', 'numeric', 'min:0', 'max:100000000000000'],
            'overstock_days' => ['required', 'integer', 'between:1,365'],
        ]);

        $this->user($request)->business()->updateOrCreate([], $attributes);

        return redirect()
            ->route('settings.index')
            ->with('status', 'Profil usaha disimpan.');
    }

    public function index(Request $request): View|RedirectResponse
    {
        $business = $this->business($request);

        if ($business === null) {
            return redirect()
                ->route('settings.index')
                ->with('status', 'Lengkapi profil usaha sebelum mengisi data analisis.');
        }

        return view('business-data.index', [
            'business' => $business,
            'products' => $business->products()->orderBy('name')->get(),
            'salesRecords' => $business->salesRecords()->with('product')->latest('sold_on')->limit(20)->get(),
            'stockMovements' => $business->stockMovements()->with('product')->latest('occurred_on')->limit(20)->get(),
            'stockCounts' => $business->stockCounts()->with('product')->latest('counted_on')->limit(20)->get(),
            'inventoryBatches' => $business->inventoryBatches()->with('product')->orderBy('expires_on')->limit(20)->get(),
            'expenses' => $business->expenses()->latest('expense_on')->limit(20)->get(),
            'capitalEntries' => $business->capitalEntries()->latest('occurred_on')->limit(20)->get(),
            'salesForecasts' => $business->salesForecasts()->with('product')->latest('period_start')->limit(20)->get(),
        ]);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
            'cost_price' => ['required', 'numeric', 'gt:0', 'max:100000000000000'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:100000000000000'],
            'opening_stock' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'in_transit_quantity' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'in_transit_days' => ['nullable', 'integer', 'between:0,365'],
            'lead_time_days' => ['required', 'integer', 'between:1,365'],
            'safety_stock' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'order_interval_days' => ['required', 'integer', 'between:1,365'],
            'pack_size' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'prices_as_of' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $duplicate = $business->products()
            ->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($attributes['name']))])
            ->exists();

        if ($duplicate) {
            return back()
                ->withErrors(['name' => 'Barang dengan nama tersebut sudah ada.'])
                ->withInput();
        }

        $business->products()->create($attributes);

        return $this->saved('Barang disimpan.');
    }

    public function updateProduct(Request $request, Product $product): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        abort_unless($product->business_id === $business->id, 404);
        $attributes = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit' => ['required', 'string', 'max:20'],
            'cost_price' => ['required', 'numeric', 'gt:0', 'max:100000000000000'],
            'selling_price' => ['required', 'numeric', 'min:0', 'max:100000000000000'],
            'in_transit_quantity' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'in_transit_days' => ['nullable', 'integer', 'between:0,365'],
            'lead_time_days' => ['required', 'integer', 'between:1,365'],
            'safety_stock' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'order_interval_days' => ['required', 'integer', 'between:1,365'],
            'pack_size' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'prices_as_of' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $product->update($attributes);

        return $this->saved('Data barang disimpan.');
    }

    public function storeSale(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'product_id' => ['required', 'integer'],
            'sold_on' => ['required', 'date', 'before_or_equal:today'],
            'quantity' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:100000000000000'],
            'is_paid' => ['required', 'boolean'],
        ]);
        $product = $business->products()->findOrFail($attributes['product_id']);

        DB::transaction(function () use ($business, $product, $attributes): void {
            $business->salesRecords()->updateOrCreate(
                [
                    'product_id' => $product->id,
                    'sold_on' => $attributes['sold_on'],
                ],
                [
                    'quantity' => $attributes['quantity'],
                    'unit_price' => $attributes['unit_price'],
                    'unit_cost' => $product->cost_price,
                    'is_paid' => $attributes['is_paid'],
                ]
            );
        });

        return $this->saved('Catatan penjualan harian disimpan.');
    }

    public function storeStockMovement(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'product_id' => ['required', 'integer'],
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'movement_type' => ['required', Rule::in(['purchase', 'adjustment'])],
            'quantity' => ['required', 'numeric', 'between:-100000000,100000000'],
            'amount_paid' => ['nullable', 'numeric', 'min:0', 'max:100000000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $product = $business->products()->findOrFail($attributes['product_id']);

        if (($attributes['movement_type'] === 'purchase' && $attributes['quantity'] <= 0)
            || ($attributes['movement_type'] === 'adjustment' && $attributes['quantity'] == 0)) {
            return back()
                ->withErrors(['quantity' => 'Pembelian harus lebih dari 0; koreksi stok tidak boleh 0.'])
                ->withInput();
        }

        $attributes['amount_paid'] = $attributes['movement_type'] === 'purchase'
            ? ($attributes['amount_paid'] ?? (float) $attributes['quantity'] * (float) $product->cost_price)
            : 0;
        $attributes['product_id'] = $product->id;
        $business->stockMovements()->create($attributes);

        return $this->saved('Perubahan stok disimpan.');
    }

    public function storeStockCount(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'product_id' => ['required', 'integer'],
            'counted_on' => ['required', 'date', 'before_or_equal:today'],
            'quantity' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);
        $product = $business->products()->findOrFail($attributes['product_id']);
        $attributes['product_id'] = $product->id;
        $business->stockCounts()->create($attributes);

        return $this->saved('Hasil hitung fisik disimpan.');
    }

    public function storeInventoryBatch(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'product_id' => ['required', 'integer'],
            'batch_code' => ['nullable', 'string', 'max:80'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'expires_on' => ['required', 'date'],
        ]);
        $product = $business->products()->findOrFail($attributes['product_id']);
        $attributes['product_id'] = $product->id;
        $business->inventoryBatches()->create($attributes);

        return $this->saved('Catatan tanggal kedaluwarsa disimpan.');
    }

    public function storeExpense(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'expense_on' => ['required', 'date', 'before_or_equal:today'],
            'category' => ['required', 'string', 'max:80'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000000000'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $business->expenses()->create($attributes);

        return $this->saved('Biaya operasional disimpan.');
    }

    public function storeCapitalEntry(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'occurred_on' => ['required', 'date', 'before_or_equal:today'],
            'entry_type' => ['required', Rule::in(['contribution', 'withdrawal'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:100000000000000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        $business->capitalEntries()->create($attributes);

        return $this->saved('Perubahan modal disimpan.');
    }

    public function storeForecast(Request $request): RedirectResponse
    {
        $business = $this->requiredBusiness($request);
        $attributes = $request->validate([
            'product_id' => ['required', 'integer'],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'projected_units' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ]);
        $product = $business->products()->findOrFail($attributes['product_id']);

        $business->salesForecasts()->updateOrCreate(
            [
                'product_id' => $product->id,
                'period_start' => $attributes['period_start'],
                'period_end' => $attributes['period_end'],
            ],
            ['projected_units' => $attributes['projected_units']]
        );

        return $this->saved('Proyeksi penjualan disimpan.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    private function business(Request $request): ?Business
    {
        return $this->user($request)->business;
    }

    private function requiredBusiness(Request $request): Business
    {
        $business = $this->business($request);
        abort_unless($business instanceof Business, 409, 'Lengkapi profil usaha terlebih dahulu.');

        return $business;
    }

    private function saved(string $message): RedirectResponse
    {
        return redirect()->route('business-data.index')->with('status', $message);
    }
}
