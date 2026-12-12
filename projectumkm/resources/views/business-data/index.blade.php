<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Data usaha · Ruang Usaha</title>
    <link rel="stylesheet" href="{{ asset('css/chatbot.css') }}">
</head>
<body>
    <main class="chat-page data-page">
        <a class="skip-link" href="#data-title">Lewati ke konten utama</a>
        <header class="page-header">
            <a class="brand" href="{{ route('home') }}" aria-label="Ruang Usaha, dashboard">
                <span class="brand-mark" aria-hidden="true">RU</span>
                <span>Ruang Usaha</span>
            </a>
            <nav class="header-nav" aria-label="Navigasi utama">
                <a class="header-link" href="{{ route('chatbot.index') }}">Percakapan</a>
                <a class="header-link" href="{{ route('settings.index') }}">Pengaturan</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="header-link" type="submit">Keluar</button>
                </form>
            </nav>
        </header>

        <section class="data-intro" aria-labelledby="data-title">
            <p class="eyebrow">CATATAN USAHA</p>
            <h1 id="data-title">Data untuk analisis</h1>
            <p class="heading-copy">Masukkan catatan yang Anda punya. Data yang kosong tidak akan dianggap bernilai nol.</p>
            @if (session('status'))
                <p class="settings-status" role="status">{{ session('status') }}</p>
            @endif
            @if ($errors->any())
                <div class="error-summary" role="alert" tabindex="-1">
                    <p>Periksa data berikut:</p>
                    <ul id="form-errors">
                        @foreach ($errors->messages() as $field => $messages)
                            @foreach ($messages as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>

        <div class="data-grid">
            <section class="data-card data-card-wide" aria-labelledby="products-title">
                <div class="data-card-heading">
                    <div>
                        <p class="eyebrow">PERSEDIAAN</p>
                        <h2 id="products-title">Barang dan harga</h2>
                    </div>
                    <span class="data-count">{{ $products->count() }} barang</span>
                </div>
                <form class="data-form" data-form-key="product-create" method="post" action="{{ route('business-data.products.store') }}">
                    @csrf
                    <input type="hidden" name="_form_key" value="product-create">
                    <div class="form-grid">
                        <div class="settings-field"><label for="product-name">Nama barang</label><input id="product-name" name="name" maxlength="120" required></div>
                        <div class="settings-field"><label for="product-unit">Satuan</label><input id="product-unit" name="unit" placeholder="pcs" maxlength="20" required></div>
                        <div class="settings-field"><label for="product-cost">Harga beli per satuan</label><input id="product-cost" name="cost_price" type="number" min="0.01" step="0.01" required></div>
                        <div class="settings-field"><label for="product-selling">Harga jual per satuan</label><input id="product-selling" name="selling_price" type="number" min="0" step="0.01" required></div>
                        <div class="settings-field"><label for="product-opening-stock">Stok awal</label><input id="product-opening-stock" name="opening_stock" type="number" min="0" step="0.001" required></div>
                        <div class="settings-field"><label for="product-in-transit">Stok dalam pengiriman</label><input id="product-in-transit" name="in_transit_quantity" type="number" min="0" step="0.001" value="0" required></div>
                        <div class="settings-field"><label for="product-transit-days">Hari sampai barang tiba</label><input id="product-transit-days" name="in_transit_days" type="number" min="0" max="365" step="1"></div>
                        <div class="settings-field"><label for="product-lead-time">Waktu pemasok (hari)</label><input id="product-lead-time" name="lead_time_days" type="number" min="1" max="365" value="3" required></div>
                        <div class="settings-field"><label for="product-safety-stock">Stok pengaman</label><input id="product-safety-stock" name="safety_stock" type="number" min="0" step="0.001" value="0" required></div>
                        <div class="settings-field"><label for="product-interval">Jarak antar pesanan (hari)</label><input id="product-interval" name="order_interval_days" type="number" min="1" max="365" value="7" required></div>
                        <div class="settings-field"><label for="product-pack-size">Isi satu kemasan</label><input id="product-pack-size" name="pack_size" type="number" min="0.001" step="0.001" value="1" required></div>
                        <div class="settings-field"><label for="product-prices-date">Tanggal harga terakhir dicek</label><input id="product-prices-date" name="prices_as_of" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                    </div>
                    <button class="secondary-button" type="submit">Simpan barang</button>
                </form>

                @if ($products->isNotEmpty())
                    <div class="product-list">
                        @foreach ($products as $product)
                            <details class="product-item">
                                <summary>
                                    <span>{{ $product->name }}</span>
                                    <span>{{ $product->unit }} · stok awal {{ $product->opening_stock }}</span>
                                </summary>
                                <form class="data-form" data-form-key="product-update-{{ $product->id }}" method="post" action="{{ route('business-data.products.update', $product) }}">
                                    @csrf
                                    @method('put')
                                    <input type="hidden" name="_form_key" value="product-update-{{ $product->id }}">
                                    <div class="form-grid">
                                        <div class="settings-field"><label for="edit-name-{{ $product->id }}">Nama barang</label><input id="edit-name-{{ $product->id }}" name="name" value="{{ $product->name }}" maxlength="120" required></div>
                                        <div class="settings-field"><label for="edit-unit-{{ $product->id }}">Satuan</label><input id="edit-unit-{{ $product->id }}" name="unit" value="{{ $product->unit }}" maxlength="20" required></div>
                                        <div class="settings-field"><label for="edit-cost-{{ $product->id }}">Harga beli</label><input id="edit-cost-{{ $product->id }}" name="cost_price" type="number" min="0.01" step="0.01" value="{{ $product->cost_price }}" required></div>
                                        <div class="settings-field"><label for="edit-selling-{{ $product->id }}">Harga jual</label><input id="edit-selling-{{ $product->id }}" name="selling_price" type="number" min="0" step="0.01" value="{{ $product->selling_price }}" required></div>
                                        <div class="settings-field"><label for="edit-transit-{{ $product->id }}">Stok dalam pengiriman</label><input id="edit-transit-{{ $product->id }}" name="in_transit_quantity" type="number" min="0" step="0.001" value="{{ $product->in_transit_quantity }}" required></div>
                                        <div class="settings-field"><label for="edit-transit-days-{{ $product->id }}">Hari sampai barang tiba</label><input id="edit-transit-days-{{ $product->id }}" name="in_transit_days" type="number" min="0" max="365" value="{{ $product->in_transit_days }}"></div>
                                        <div class="settings-field"><label for="edit-lead-{{ $product->id }}">Waktu pemasok (hari)</label><input id="edit-lead-{{ $product->id }}" name="lead_time_days" type="number" min="1" max="365" value="{{ $product->lead_time_days }}" required></div>
                                        <div class="settings-field"><label for="edit-safety-{{ $product->id }}">Stok pengaman</label><input id="edit-safety-{{ $product->id }}" name="safety_stock" type="number" min="0" step="0.001" value="{{ $product->safety_stock }}" required></div>
                                        <div class="settings-field"><label for="edit-interval-{{ $product->id }}">Jarak antar pesanan (hari)</label><input id="edit-interval-{{ $product->id }}" name="order_interval_days" type="number" min="1" max="365" value="{{ $product->order_interval_days }}" required></div>
                                        <div class="settings-field"><label for="edit-pack-{{ $product->id }}">Isi satu kemasan</label><input id="edit-pack-{{ $product->id }}" name="pack_size" type="number" min="0.001" step="0.001" value="{{ $product->pack_size }}" required></div>
                                        <div class="settings-field"><label for="edit-prices-date-{{ $product->id }}">Tanggal harga terakhir dicek</label><input id="edit-prices-date-{{ $product->id }}" name="prices_as_of" type="date" value="{{ $product->prices_as_of->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                                    </div>
                                    <button class="secondary-button" type="submit">Simpan perubahan barang</button>
                                </form>
                            </details>
                        @endforeach
                    </div>
                @else
                    <p class="empty-note">Belum ada barang. Tambahkan barang untuk mulai mencatat penjualan dan stok.</p>
                @endif
            </section>

            @if ($products->isNotEmpty())
                <section class="data-card" aria-labelledby="sales-title">
                    <p class="eyebrow">PENJUALAN</p>
                    <h2 id="sales-title">Catat penjualan harian</h2>
                    <p class="field-help">Satu catatan per barang per tanggal. Menyimpan ulang tanggal yang sama akan memperbarui catatan.</p>
                    <form class="data-form" data-form-key="sales" method="post" action="{{ route('business-data.sales.store') }}">
                        @csrf
                        <input type="hidden" name="_form_key" value="sales">
                        <div class="settings-field"><label for="sale-product">Barang</label><select id="sale-product" name="product_id" required>@foreach ($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></div>
                        <div class="settings-field"><label for="sale-date">Tanggal</label><input id="sale-date" name="sold_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                        <div class="settings-field"><label for="sale-quantity">Jumlah terjual</label><input id="sale-quantity" name="quantity" type="number" min="0" step="0.001" required></div>
                        <div class="settings-field"><label for="sale-price">Harga jual per satuan</label><input id="sale-price" name="unit_price" type="number" min="0" step="0.01" required></div>
                        <div class="settings-field"><label for="sale-paid">Pembayaran</label><select id="sale-paid" name="is_paid" required><option value="1">Sudah dibayar</option><option value="0">Belum dibayar</option></select></div>
                        <button class="secondary-button" type="submit">Simpan penjualan</button>
                    </form>
                    <details class="record-history">
                        <summary>Riwayat penjualan terbaru ({{ $salesRecords->count() }})</summary>
                        <ul class="record-list">
                            @forelse ($salesRecords as $record)
                                <li>{{ $record->sold_on->toDateString() }} · {{ $record->product->name }}: {{ $record->quantity }} {{ $record->product->unit }} @ Rp {{ number_format((float) $record->unit_price, 0, ',', '.') }} per satuan · {{ $record->is_paid ? 'sudah dibayar' : 'belum dibayar' }}</li>
                            @empty
                                <li>Belum ada catatan penjualan.</li>
                            @endforelse
                        </ul>
                    </details>
                </section>

                <section class="data-card" aria-labelledby="movement-title">
                    <p class="eyebrow">STOK</p>
                    <h2 id="movement-title">Pembelian atau koreksi</h2>
                    <form class="data-form" data-form-key="stock-movement" method="post" action="{{ route('business-data.stock-movements.store') }}">
                        @csrf
                        <input type="hidden" name="_form_key" value="stock-movement">
                        <div class="settings-field"><label for="movement-product">Barang</label><select id="movement-product" name="product_id" required>@foreach ($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></div>
                        <div class="settings-field"><label for="movement-date">Tanggal</label><input id="movement-date" name="occurred_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                        <div class="settings-field"><label for="movement-type">Jenis catatan</label><select id="movement-type" name="movement_type" required><option value="purchase">Barang diterima</option><option value="adjustment">Koreksi stok</option></select></div>
                        <div class="settings-field"><label for="movement-quantity">Jumlah</label><input id="movement-quantity" name="quantity" type="number" step="0.001" required><span class="field-help">Pembelian: angka positif. Koreksi: positif atau negatif.</span></div>
                        <div class="settings-field"><label for="movement-paid">Jumlah yang dibayar <span class="field-optional">(opsional)</span></label><input id="movement-paid" name="amount_paid" type="number" min="0" step="0.01"><span class="field-help">Jika kosong, sistem memperkirakan dari harga beli barang.</span></div>
                        <div class="settings-field"><label for="movement-note">Catatan <span class="field-optional">(opsional)</span></label><input id="movement-note" name="note" maxlength="255"></div>
                        <button class="secondary-button" type="submit">Simpan perubahan stok</button>
                    </form>
                    <details class="record-history">
                        <summary>Riwayat perubahan stok terbaru ({{ $stockMovements->count() }})</summary>
                        <ul class="record-list">
                            @forelse ($stockMovements as $movement)
                                <li>{{ $movement->occurred_on->toDateString() }} · {{ $movement->product->name }} · {{ $movement->movement_type === 'purchase' ? 'barang diterima' : 'koreksi stok' }}: {{ $movement->quantity }} {{ $movement->product->unit }}@if ($movement->note) · {{ $movement->note }}@endif</li>
                            @empty
                                <li>Belum ada catatan perubahan stok.</li>
                            @endforelse
                        </ul>
                    </details>
                </section>

                <section class="data-card" aria-labelledby="count-title">
                    <p class="eyebrow">HITUNG FISIK</p>
                    <h2 id="count-title">Catat stok fisik</h2>
                    <form class="data-form" data-form-key="stock-count" method="post" action="{{ route('business-data.stock-counts.store') }}">
                        @csrf
                        <input type="hidden" name="_form_key" value="stock-count">
                        <div class="settings-field"><label for="count-product">Barang</label><select id="count-product" name="product_id" required>@foreach ($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></div>
                        <div class="settings-field"><label for="count-date">Tanggal hitung</label><input id="count-date" name="counted_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                        <div class="settings-field"><label for="count-quantity">Jumlah fisik</label><input id="count-quantity" name="quantity" type="number" min="0" step="0.001" required></div>
                        <button class="secondary-button" type="submit">Simpan hitung fisik</button>
                    </form>
                    <details class="record-history">
                        <summary>Hasil hitung fisik terbaru ({{ $stockCounts->count() }})</summary>
                        <ul class="record-list">
                            @forelse ($stockCounts as $count)
                                <li>{{ $count->counted_on->toDateString() }} · {{ $count->product->name }}: {{ $count->quantity }} {{ $count->product->unit }}</li>
                            @empty
                                <li>Belum ada hasil hitung fisik.</li>
                            @endforelse
                        </ul>
                    </details>
                </section>

                <section class="data-card" aria-labelledby="expiry-title">
                    <p class="eyebrow">KEDALUWARSA</p>
                    <h2 id="expiry-title">Catat batch barang</h2>
                    <form class="data-form" data-form-key="inventory-batch" method="post" action="{{ route('business-data.inventory-batches.store') }}">
                        @csrf
                        <input type="hidden" name="_form_key" value="inventory-batch">
                        <div class="settings-field"><label for="batch-product">Barang</label><select id="batch-product" name="product_id" required>@foreach ($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></div>
                        <div class="settings-field"><label for="batch-code">Kode batch <span class="field-optional">(opsional)</span></label><input id="batch-code" name="batch_code" maxlength="80"></div>
                        <div class="settings-field"><label for="batch-quantity">Jumlah dalam batch</label><input id="batch-quantity" name="quantity" type="number" min="0.001" step="0.001" required></div>
                        <div class="settings-field"><label for="batch-expiry">Tanggal kedaluwarsa</label><input id="batch-expiry" name="expires_on" type="date" required></div>
                        <button class="secondary-button" type="submit">Simpan batch</button>
                    </form>
                    <details class="record-history">
                        <summary>Batch kedaluwarsa terbaru ({{ $inventoryBatches->count() }})</summary>
                        <ul class="record-list">
                            @forelse ($inventoryBatches as $batch)
                                <li>{{ $batch->product->name }} · {{ $batch->batch_code ?: 'tanpa kode' }} · {{ $batch->quantity }} {{ $batch->product->unit }} · kedaluwarsa {{ $batch->expires_on->toDateString() }}</li>
                            @empty
                                <li>Belum ada catatan batch.</li>
                            @endforelse
                        </ul>
                    </details>
                </section>

                <section class="data-card" aria-labelledby="forecast-title">
                    <p class="eyebrow">PROYEKSI</p>
                    <h2 id="forecast-title">Simpan proyeksi penjualan</h2>
                    <form class="data-form" data-form-key="forecast" method="post" action="{{ route('business-data.forecasts.store') }}">
                        @csrf
                        <input type="hidden" name="_form_key" value="forecast">
                        <div class="settings-field"><label for="forecast-product">Barang</label><select id="forecast-product" name="product_id" required>@foreach ($products as $product)<option value="{{ $product->id }}">{{ $product->name }}</option>@endforeach</select></div>
                        <div class="settings-field"><label for="forecast-start">Mulai periode</label><input id="forecast-start" name="period_start" type="date" required></div>
                        <div class="settings-field"><label for="forecast-end">Akhir periode</label><input id="forecast-end" name="period_end" type="date" required></div>
                        <div class="settings-field"><label for="forecast-units">Proyeksi jumlah terjual</label><input id="forecast-units" name="projected_units" type="number" min="0" step="0.001" required></div>
                        <button class="secondary-button" type="submit">Simpan proyeksi</button>
                    </form>
                    <details class="record-history">
                        <summary>Proyeksi terbaru ({{ $salesForecasts->count() }})</summary>
                        <ul class="record-list">
                            @forelse ($salesForecasts as $forecast)
                                <li>{{ $forecast->product->name }} · {{ $forecast->period_start->toDateString() }}–{{ $forecast->period_end->toDateString() }} · proyeksi {{ $forecast->projected_units }} {{ $forecast->product->unit }}</li>
                            @empty
                                <li>Belum ada proyeksi penjualan.</li>
                            @endforelse
                        </ul>
                    </details>
                </section>
            @endif

            <section class="data-card" aria-labelledby="expense-title">
                <p class="eyebrow">BIAYA</p>
                <h2 id="expense-title">Catat biaya operasional</h2>
                <form class="data-form" data-form-key="expense" method="post" action="{{ route('business-data.expenses.store') }}">
                    @csrf
                    <input type="hidden" name="_form_key" value="expense">
                    <div class="settings-field"><label for="expense-date">Tanggal</label><input id="expense-date" name="expense_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                    <div class="settings-field"><label for="expense-category">Jenis biaya</label><input id="expense-category" name="category" maxlength="80" placeholder="Listrik" required></div>
                    <div class="settings-field"><label for="expense-amount">Jumlah rupiah</label><input id="expense-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                    <div class="settings-field"><label for="expense-description">Catatan <span class="field-optional">(opsional)</span></label><input id="expense-description" name="description" maxlength="255"></div>
                    <button class="secondary-button" type="submit">Simpan biaya</button>
                </form>
                <details class="record-history">
                    <summary>Biaya terbaru ({{ $expenses->count() }})</summary>
                    <ul class="record-list">
                        @forelse ($expenses as $expense)
                            <li>{{ $expense->expense_on->toDateString() }} · {{ $expense->category }} · Rp {{ number_format((float) $expense->amount, 0, ',', '.') }}@if ($expense->description) · {{ $expense->description }}@endif</li>
                        @empty
                            <li>Belum ada catatan biaya.</li>
                        @endforelse
                    </ul>
                </details>
            </section>

            <section class="data-card" aria-labelledby="capital-title">
                <p class="eyebrow">MODAL</p>
                <h2 id="capital-title">Catat tambahan atau penarikan</h2>
                <form class="data-form" data-form-key="capital-entry" method="post" action="{{ route('business-data.capital-entries.store') }}">
                    @csrf
                    <input type="hidden" name="_form_key" value="capital-entry">
                    <div class="settings-field"><label for="capital-date">Tanggal</label><input id="capital-date" name="occurred_on" type="date" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required></div>
                    <div class="settings-field"><label for="capital-type">Jenis perubahan</label><select id="capital-type" name="entry_type" required><option value="contribution">Tambahan modal</option><option value="withdrawal">Penarikan modal</option></select></div>
                    <div class="settings-field"><label for="capital-amount">Jumlah rupiah</label><input id="capital-amount" name="amount" type="number" min="0.01" step="0.01" required></div>
                    <div class="settings-field"><label for="capital-note">Catatan <span class="field-optional">(opsional)</span></label><input id="capital-note" name="note" maxlength="255"></div>
                    <button class="secondary-button" type="submit">Simpan perubahan modal</button>
                </form>
                <details class="record-history">
                    <summary>Perubahan modal terbaru ({{ $capitalEntries->count() }})</summary>
                    <ul class="record-list">
                        @forelse ($capitalEntries as $entry)
                            <li>{{ $entry->occurred_on->toDateString() }} · {{ $entry->entry_type === 'contribution' ? 'tambahan modal' : 'penarikan modal' }} · Rp {{ number_format((float) $entry->amount, 0, ',', '.') }}@if ($entry->note) · {{ $entry->note }}@endif</li>
                        @empty
                            <li>Belum ada catatan perubahan modal.</li>
                        @endforelse
                    </ul>
                </details>
            </section>
        </div>

        <p class="disclaimer">Data usaha tersimpan di akun Anda. Hanya ringkasan yang Anda setujui yang dikirim ke Gemini.</p>
    </main>
    @if ($errors->any())
        <script>
            const formKey = @json(old('_form_key'));
            const failedFieldNames = @json($errors->keys());
            const oldValues = @json(old());
            const form = Array.from(document.querySelectorAll('form[data-form-key]'))
                .find((candidate) => candidate.dataset.formKey === formKey);

            if (form) {
                Object.entries(oldValues).forEach(([name, value]) => {
                    if (name.startsWith('_') || value === null || typeof value === 'object') {
                        return;
                    }

                    const field = form.elements.namedItem(name);
                    if (field && field.type !== 'hidden' && field.type !== 'submit') {
                        field.value = String(value);
                    }
                });

                let firstInvalidField;
                failedFieldNames.forEach((name) => {
                    const field = form.elements.namedItem(name);
                    if (!field || field.type === 'hidden') {
                        return;
                    }

                    field.setAttribute('aria-invalid', 'true');
                    const descriptions = (field.getAttribute('aria-describedby') || '').split(' ').filter(Boolean);
                    descriptions.push('form-errors');
                    field.setAttribute('aria-describedby', [...new Set(descriptions)].join(' '));
                    if (!firstInvalidField) {
                        firstInvalidField = field;
                    }
                });

                firstInvalidField?.focus();
            } else {
                document.querySelector('.error-summary')?.focus();
            }
        </script>
    @endif
</body>
</html>
