<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · Ruang Usaha</title>
    <link rel="stylesheet" href="{{ asset('css/chatbot.css') }}">
</head>
<body>
    <main class="chat-page auth-page">
        <a class="skip-link" href="#auth-title">Lewati ke konten utama</a>
        <section class="settings-card auth-card" aria-labelledby="auth-title">
            <a class="brand auth-brand" href="{{ route('login') }}">
                <span class="brand-mark" aria-hidden="true">RU</span>
                <span>Ruang Usaha</span>
            </a>
            <p class="eyebrow">AKUN USAHA</p>
            <h1 id="auth-title">Masuk</h1>
            <p class="heading-copy">Masuk untuk melihat catatan dan analisis usaha Anda.</p>

            @if ($errors->any())
                <p class="settings-error auth-error" role="alert">{{ $errors->first() }}</p>
            @endif

            <form class="settings-form" method="post" action="{{ route('login.store') }}">
                @csrf
                <div class="settings-field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" autocomplete="email" value="{{ old('email') }}" @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif required autofocus>
                    @error('email')
                        <p class="settings-error" id="email-error">{{ $message }}</p>
                    @enderror
                </div>
                <div class="settings-field">
                    <label for="password">Kata sandi</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif required>
                    @error('password')
                        <p class="settings-error" id="password-error">{{ $message }}</p>
                    @enderror
                </div>
                <label class="remember-check">
                    <input name="remember" type="checkbox" value="1">
                    <span>Ingat saya</span>
                </label>
                <button class="primary-button" type="submit">Masuk</button>
            </form>

            <p class="settings-note">Belum punya akun? <a class="inline-link" href="{{ route('register') }}">Daftar akun usaha</a>.</p>
        </section>
    </main>
</body>
</html>
