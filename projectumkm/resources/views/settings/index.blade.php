<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pengaturan usaha</title>
    <link rel="stylesheet" href="{{ asset('css/chatbot.css') }}">
</head>
<body>
    <main class="chat-page">
        <a class="skip-link" href="#settings-title">Lewati ke konten utama</a>
        <header class="page-header">
            <a class="brand" href="{{ route('home') }}" aria-label="Ruang Usaha, dashboard">
                <span class="brand-mark" aria-hidden="true">RU</span>
                <span>Ruang Usaha</span>
            </a>
            <nav class="header-nav" aria-label="Navigasi utama">
                <a class="header-link" href="{{ route('chatbot.index') }}">Percakapan</a>
                <a class="header-link" href="{{ route('business-data.index') }}">Data usaha</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="header-link" type="submit">Keluar</button>
                </form>
            </nav>
        </header>

        <section class="settings-card" aria-labelledby="settings-title">
            <p class="eyebrow">PENGATURAN USAHA</p>
            <h1 id="settings-title">Profil usaha</h1>
            <p class="heading-copy">Data ini dipakai untuk memberi konteks pada analisis. Isikan hanya informasi usaha.</p>

            @if (session('status'))
                <p class="settings-status" role="status">{{ session('status') }}</p>
            @endif

            <form class="settings-form" method="post" action="{{ route('settings.save') }}">
                @csrf
                <div class="settings-field">
                    <label for="name">Nama usaha</label>
                    <input id="name" name="name" type="text" maxlength="120" autocomplete="organization" value="{{ old('name', $business?->name ?? '') }}" @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif required>
                    @error('name')
                        <p class="settings-error" id="name-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="business_type">Jenis usaha</label>
                    <input id="business_type" name="business_type" type="text" maxlength="80" placeholder="Warung sembako" value="{{ old('business_type', $business?->business_type ?? '') }}" @if ($errors->has('business_type')) aria-invalid="true" aria-describedby="business-type-error" @endif required>
                    @error('business_type')
                        <p class="settings-error" id="business-type-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="regency_city">Kabupaten/kota</label>
                    <input id="regency_city" name="regency_city" type="text" maxlength="80" autocomplete="address-level2" value="{{ old('regency_city', $business?->regency_city ?? '') }}" @if ($errors->has('regency_city')) aria-invalid="true" aria-describedby="regency-city-error" @endif required>
                    @error('regency_city')
                        <p class="settings-error" id="regency-city-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="district">Kecamatan</label>
                    <input id="district" name="district" type="text" maxlength="80" autocomplete="address-level3" value="{{ old('district', $business?->district ?? '') }}" @if ($errors->has('district')) aria-invalid="true" aria-describedby="district-error" @endif required>
                    @error('district')
                        <p class="settings-error" id="district-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="competitive_advantage">Keunggulan usaha <span class="field-optional">(opsional)</span></label>
                    <input id="competitive_advantage" name="competitive_advantage" type="text" maxlength="255" value="{{ old('competitive_advantage', $business?->competitive_advantage ?? '') }}" @if ($errors->has('competitive_advantage')) aria-invalid="true" aria-describedby="advantage-error" @endif>
                    @error('competitive_advantage')
                        <p class="settings-error" id="advantage-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="buyer_type">Jenis pembeli utama <span class="field-optional">(opsional)</span></label>
                    <input id="buyer_type" name="buyer_type" type="text" maxlength="120" value="{{ old('buyer_type', $business?->buyer_type ?? '') }}" @if ($errors->has('buyer_type')) aria-invalid="true" aria-describedby="buyer-type-error" @endif>
                    @error('buyer_type')
                        <p class="settings-error" id="buyer-type-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="initial_capital">Modal awal (rupiah)</label>
                    <input id="initial_capital" name="initial_capital" type="number" inputmode="decimal" min="0" step="0.01" value="{{ old('initial_capital', $business?->initial_capital ?? 0) }}" @if ($errors->has('initial_capital')) aria-invalid="true" aria-describedby="capital-error" @endif required>
                    @error('initial_capital')
                        <p class="settings-error" id="capital-error">{{ $message }}</p>
                    @enderror
                </div>

                <div class="settings-field">
                    <label for="overstock_days">Ambang stok menumpuk (hari)</label>
                    <input id="overstock_days" name="overstock_days" type="number" inputmode="numeric" min="1" max="365" step="1" value="{{ old('overstock_days', $business?->overstock_days ?? 30) }}" @if ($errors->has('overstock_days')) aria-invalid="true" aria-describedby="overstock-days-error" @endif required>
                    @error('overstock_days')
                        <p class="settings-error" id="overstock-days-error">{{ $message }}</p>
                    @enderror
                </div>

                <button class="primary-button" type="submit">Simpan profil usaha</button>
            </form>

            <p class="settings-note">Data disimpan permanen pada akun ini. Lokasi dan informasi usaha tidak dikirim ke Gemini sebelum Anda memberi persetujuan di percakapan.</p>
        </section>
    </main>
    @if ($errors->any())
        <script>
            document.querySelector('[aria-invalid="true"]')?.focus();
        </script>
    @endif
</body>
</html>
