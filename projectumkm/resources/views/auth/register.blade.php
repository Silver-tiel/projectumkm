<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Daftar · Ruang Usaha</title>
    <link rel="stylesheet" href="{{ asset('css/chatbot.css') }}">
</head>
<body>
    <main class="chat-page auth-page">
        <a class="skip-link" href="#auth-title">Lewati ke konten utama</a>
        <section class="settings-card auth-card" aria-labelledby="auth-title">
            <a class="brand auth-brand" href="{{ route('register') }}">
                <span class="brand-mark" aria-hidden="true">RU</span>
                <span>Ruang Usaha</span>
            </a>
            <p class="eyebrow">AKUN USAHA</p>
            <h1 id="auth-title">Buat akun</h1>
            <p class="heading-copy">Catatan usaha hanya dapat dilihat setelah masuk ke akun ini.</p>

            @if ($errors->any())
                <p class="settings-error auth-error" role="alert">{{ $errors->first() }}</p>
            @endif

            <form class="settings-form" method="post" action="{{ route('register.store') }}">
                @csrf
                <div class="settings-field">
                    <label for="name">Nama</label>
                    <input id="name" name="name" type="text" autocomplete="name" maxlength="120" value="{{ old('name') }}" @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif required autofocus>
                    @error('name')
                        <p class="settings-error" id="name-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="settings-field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif required>
                    @error('email')
                        <p class="settings-error" id="email-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="settings-field">
                    <label for="password">Kata sandi</label>
                    <p class="field-help">Gunakan sedikitnya 10 karakter.</p>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="10" @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif required>
                    @error('password')
                        <p class="settings-error" id="password-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="settings-field">
                    <label for="password_confirmation">Ulangi kata sandi</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" @if ($errors->has('password')) aria-describedby="password-error" @endif required>
                </div>
                <button class="primary-button" type="submit">Buat akun</button>
            </form>

            <p class="settings-note">Sudah punya akun? <a class="inline-link" href="{{ route('login') }}">Masuk</a>.</p>
        </section>
    </main>
</body>
</html>
