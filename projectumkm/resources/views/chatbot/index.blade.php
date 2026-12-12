<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Asisten Usaha</title>
    <link rel="stylesheet" href="{{ asset('css/chatbot.css') }}">
</head>
<body>
    <main
        class="chat-page"
        data-message-url="{{ route('chatbot.message') }}"
        data-simulation-url="{{ route('chatbot.simulate') }}"
        data-explanation-url="{{ route('chatbot.analyze') }}"
        data-decision-url="{{ route('chatbot.decide') }}"
        data-evaluation-url="{{ route('chatbot.evaluate') }}"
        data-reset-url="{{ route('chatbot.reset') }}"
        data-settings-url="{{ route('settings.index') }}"
        data-analysis-url="{{ route('analysis.run') }}"
        data-suggestion-decision-url="{{ route('suggestions.decide', ['suggestion' => 0]) }}"
        data-suggestion-revision-url="{{ route('suggestions.revise', ['suggestion' => 0]) }}"
        data-has-business-location="{{ $business ? 'true' : 'false' }}"
    >
        <a class="skip-link" href="#page-title">Lewati ke konten utama</a>
        <header class="page-header">
            <a class="brand" href="{{ route('home') }}" aria-label="Ruang Usaha, dashboard">
                <span class="brand-mark" aria-hidden="true">RU</span>
                <span>Ruang Usaha</span>
            </a>
            <nav class="header-nav" aria-label="Navigasi utama">
                <a class="header-link" href="{{ route('business-data.index') }}">Data usaha</a>
                <a class="header-link" href="{{ route('settings.index') }}">Pengaturan</a>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button class="header-link" type="submit">Keluar</button>
                </form>
            </nav>
        </header>

        <section class="chat-card" aria-labelledby="page-title">
            <div class="chat-heading">
                <div>
                    <p class="eyebrow">ASISTEN UMKM</p>
                    <h1 id="page-title">Mari bicarakan usaha Anda</h1>
                    <p class="heading-copy">Periksa laba, stok, selisih, kedaluwarsa, modal, atau proyeksi usaha.</p>
                </div>
                <span class="availability"><span aria-hidden="true"></span> Anda pegang kendali</span>
            </div>

            <ol class="flow-steps" aria-label="Tahapan bantuan">
                <li class="flow-step is-current" data-step="1" aria-current="step">
                    <span>1</span><strong>Percakapan</strong>
                </li>
                <li class="flow-step" data-step="2">
                    <span>2</span><strong>Simulasi</strong>
                </li>
                <li class="flow-step" data-step="3">
                    <span>3</span><strong>Keputusan</strong>
                </li>
                <li class="flow-step" data-step="4">
                    <span>4</span><strong>Evaluasi</strong>
                </li>
            </ol>

            <label class="consent-check" for="ai-consent">
                <input id="ai-consent" type="checkbox" value="yes">
                <span>Saya setuju ringkasan catatan usaha dan hasil hitung dikirim ke Gemini untuk dijelaskan. Perhitungan dilakukan oleh sistem. Jangan masukkan data pribadi pelanggan atau rahasia.</span>
            </label>

            <section class="analysis-picker" aria-labelledby="analysis-title">
                <div>
                    <p class="eyebrow">ANALISIS USAHA</p>
                    <h2 id="analysis-title">Apa yang ingin Anda periksa?</h2>
                    <p class="heading-copy">Angka dihitung dari catatan usaha. Gemini membantu menjelaskan hasilnya.</p>
                </div>
                @if ($business)
                    <form id="analysis-form" class="analysis-form">
                        <div class="analysis-field">
                            <label for="analysis-type">Jenis analisis</label>
                            <select id="analysis-type" name="analysis_type" required>
                                <option value="gross_net_profit">Laba kotor dan laba bersih</option>
                                <option value="stockout_lost_sales">Stok habis dan penjualan berisiko hilang</option>
                                <option value="stock_discrepancy">Selisih stok yang belum terjelaskan</option>
                                <option value="expiry_overstock">Risiko kedaluwarsa atau stok menumpuk</option>
                                <option value="capital_status">Kas dan modal tertahan di stok</option>
                                <option value="forecast_variance">Proyeksi dibanding realisasi</option>
                            </select>
                        </div>
                        <div class="analysis-field">
                            <label for="analysis-product">Barang</label>
                            <select id="analysis-product" name="product_id">
                                <option value="">Semua barang</option>
                                @foreach ($business->products as $product)
                                    <option value="{{ $product->id }}">{{ $product->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="analysis-date-fields">
                            <div class="analysis-field">
                                <label for="analysis-from">Dari tanggal</label>
                                <input id="analysis-from" name="from_date" type="date" value="{{ now()->subDays(29)->toDateString() }}" required>
                            </div>
                            <div class="analysis-field">
                                <label for="analysis-to">Sampai tanggal</label>
                                <input id="analysis-to" name="to_date" type="date" value="{{ today()->toDateString() }}" required>
                            </div>
                        </div>
                        <label class="consent-check limited-data-check" for="continue-limited-data" hidden>
                            <input id="continue-limited-data" name="continue_with_limited_data" type="checkbox" value="1">
                            <span>Saya memahami data belum cukup dan tetap ingin melihat gambaran awal.</span>
                        </label>
                        <button class="primary-button" type="submit" id="run-analysis">Jalankan analisis</button>
                    </form>
                @else
                    <p class="settings-note">Lengkapi profil usaha dan tambahkan catatan di <a class="inline-link" href="{{ route('settings.index') }}">Pengaturan</a> serta <a class="inline-link" href="{{ route('business-data.index') }}">Data usaha</a> untuk memulai.</p>
                @endif
            </section>

            <div class="conversation" id="conversation" role="log" aria-label="Percakapan dengan asisten">
                @forelse ($chatHistory as $turn)
                    <article class="message {{ $turn['role'] === 'user' ? 'message-user' : 'message-assistant' }}">
                        @if ($turn['role'] !== 'user')
                            <span class="message-avatar" aria-hidden="true">RU</span>
                        @endif
                        <div class="message-bubble">
                            <p class="message-label">{{ $turn['role'] === 'user' ? 'Anda' : 'Asisten' }}</p>
                            <p class="message-text">{{ $turn['text'] }}</p>
                        </div>
                    </article>
                @empty
                    <article class="message message-assistant">
                        <span class="message-avatar" aria-hidden="true">RU</span>
                        <div class="message-bubble">
                            <p class="message-label">Asisten</p>
                            <p class="message-text">Selamat datang! Apa yang ingin Anda lakukan hari ini? Anda bisa memeriksa laba, stok, modal, atau proyeksi usaha.</p>
                        </div>
                    </article>
                @endforelse

                <div class="chat-suggestions" aria-label="Mulai percakapan">
                    <button class="quick-action" type="button" data-action="begin-simulation">Mulai simulasi stok</button>
                    <button class="quick-action" type="button" data-action="chat-prompt" data-prompt="Bagaimana cara memahami laba kotor dan laba bersih dari catatan saya?">Tanya soal laba</button>
                </div>
            </div>

            <form class="chat-composer" id="chat-form">
                <label class="sr-only" for="chat-input">Tulis pesan atau jawaban</label>
                <input id="chat-input" name="message" type="text" maxlength="2000" autocomplete="off" placeholder="Tulis pesan Anda..." required>
                <button class="primary-button" type="submit" id="send-button">
                    <span>Kirim</span>
                    <svg aria-hidden="true" viewBox="0 0 20 20" width="18" height="18">
                        <path d="M3 10h13M10 4l6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </form>

            <p class="external-note">
                Lokasi usaha:
                @if ($business)
                    {{ $business->district }}, {{ $business->regency_city }}.
                @else
                    Belum diatur.
                @endif
                <a class="inline-link" href="{{ route('settings.index') }}">Atur profil di Pengaturan</a>.
                Data harga pasar/BPS belum terhubung; asisten tidak mengakses GPS.
            </p>
            <p class="chat-status" id="chat-status" role="status" aria-live="polite"></p>
            <p class="disclaimer">Perhitungan dibuat oleh sistem; Gemini hanya membantu menjelaskan. Keputusan tetap pada Anda. Chat tersimpan sementara di sesi Laravel.</p>
        </section>
    </main>
    <script src="{{ asset('js/chatbot.js') }}" defer></script>
</body>
</html>
