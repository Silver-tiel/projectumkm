# Percakapan dan simulasi chatbot UMKM

Halaman chatbot memakai percakapan sebagai tampilan utama. Pengguna dapat bertanya bebas, atau memilih untuk memulai simulasi stok yang mengumpulkan data secara bertahap dalam chat:

1. Pengguna menyetujui pengiriman chat dan ringkasan simulasi/evaluasi ke Gemini.
2. Percakapan bebas dikirim ke Gemini dengan konteks maksimal 10 pesan yang disimpan di sesi.
3. Pengguna mengatur kabupaten/kota dan kecamatan secara manual di halaman Pengaturan. Saat simulasi, asisten menanyakan barang, stok, penjualan, waktu kirim, dan harga beli.
4. Setelah pengguna memeriksa ringkasan, backend menghitung titik pesan ulang, stok sasaran, jumlah pesanan, biaya, dan proyeksi penjualan tujuh hari.
5. Ringkasan hasil hitung dikirim ke Gemini hanya untuk dijelaskan. Gemini tidak menentukan atau menghitung ulang angka.
6. Pemilik usaha dapat menyetujui, mengubah data lewat percakapan, atau menolak saran.
7. Setelah keputusan disimpan, pemilik usaha memasukkan realisasi penjualan tujuh hari. Backend menghitung selisih terhadap proyeksi dan Gemini menjelaskannya.

Persetujuan diberikan sebelum data simulasi dikirim ke layanan Gemini. API key hanya dibaca di backend. Bila Gemini tidak tersedia, hasil mesin hitung tetap ditampilkan bersama pesan bahwa analisis AI belum tersedia. Tidak ada barang yang dipesan atau stok yang diubah otomatis.

Lokasi diatur manual sebagai kabupaten/kota dan kecamatan di halaman Pengaturan, lalu digunakan otomatis pada simulasi dan ringkasan yang dikirim setelah pengguna menyetujui. Pilihan lokasi disimpan sementara di sesi Laravel, belum terikat akun. Aplikasi tidak meminta koordinat GPS. Lokasi saat ini hanya menjadi konteks penjelasan; harga pasar, BPS, dan data eksternal lokal belum diambil.

## Konfigurasi Gemini

Isi `.env`:

```dotenv
GEMINI_API_KEY=isi_api_key_anda
GEMINI_MODEL=gemini-2.5-flash
```

Kemudian bersihkan cache konfigurasi:

```sh
php artisan config:clear
```

Buka `/chatbot`. Atur lokasi usaha di `/settings`; lokasi tersebut tersimpan sementara di sesi Laravel dan dipakai otomatis untuk simulasi. API key jangan diletakkan di JavaScript, Blade, atau aplikasi ponsel. Jangan commit `.env`.

## Batas versi dasar

- Login, registrasi, dan alur persetujuan akun tetap perlu disambungkan ke autentikasi aplikasi.
- Data eksternal BPS/harga belum terhubung; sistem memberi tahu pengguna dan memakai input manual.
- Percakapan, simulasi, keputusan, dan evaluasi tersimpan sementara di sesi Laravel, belum di database permanen atau terikat akun.
- Evaluasi membandingkan proyeksi penjualan tujuh hari dengan jumlah aktual yang dimasukkan pengguna. Belum ada job penjadwalan atau pembacaan POS otomatis.
- Belum mencakup analisis laba, skenario harga, atau saran keuangan.
