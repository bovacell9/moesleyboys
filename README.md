Pantai Istambul — Instruksi Singkat

Ringkasan perubahan
- Menambahkan cropper client-side (`image_crop.js`) untuk admin saat upload gambar.
- Upload sekarang dikonversi ke JPEG di server (GD) dan disimpan ke `C:\xampp\uploads\foto obyek`.
- `serve_image.php` melayani gambar dari `C:\xampp\uploads\foto obyek` (fallback ke `C:\xampp\uploads\places`).
- `migrate_images.php` memindahkan dan mengkonversi file lama dari `uploads/places/` ke `C:\xampp\uploads\foto obyek` dan memperbarui DB.
- CSRF, validasi MIME, dan batas ukuran (5MB) sudah diterapkan.

Prasyarat
- XAMPP pada Windows (Apache + PHP + MySQL).
- Ekstensi GD tersedia di PHP (umumnya aktif pada XAMPP).
- Akses administrator ke aplikasi web untuk menjalankan migrasi dari browser.

Membuat folder tujuan dan memberikan izin (PowerShell, jalankan sebagai Administrator jika perlu)

```powershell
# Buat folder target (jika belum ada)
New-Item -ItemType Directory -Force -Path 'C:\xampp\uploads\foto obyek'

# Beri izin penuh sementara untuk pengujian (development). Ganti 'Everyone' kalau perlu user spesifik.
icacls 'C:\xampp\uploads\foto obyek' /grant Everyone:(OI)(CI)F /T
```

Catatan: untuk produksi, jangan gunakan `Everyone:(OI)(CI)F`; tetapkan user Apache atau akun service yang menjalankan proses web.

Menjalankan migrasi
1. Login ke aplikasi sebagai admin melalui `http://localhost/pantai-istambul/login.php`.
2. Buka `http://localhost/pantai-istambul/migrate_images.php`.
3. Skrip akan memproses file yang ditemukan di `uploads/places/` yang ter-referensi di DB, mengkonversi ke JPG, menyimpannya ke `C:\xampp\uploads\foto obyek` dengan penamaan `{place_base}_01.jpg`, `{place_base}_02.jpg`, dan memperbarui kolom `place_images.filename` di database.

Catatan penting:
- Backup file `uploads/places/` dan database sebelum menjalankan migrasi.
- Skrip migrasi berjalan via browser karena memerlukan session login. Hindari menjalankan skrip ini berulang tanpa backup.

Menguji upload baru (admin)
1. Login sebagai admin.
2. Buka `http://localhost/pantai-istambul/add_place.php`.
3. Isi data obyek, pilih satu atau beberapa gambar, klik tombol `Crop` untuk melakukan crop (opsional) lalu `Simpan`.
4. Setelah berhasil, periksa folder `C:\xampp\uploads\foto obyek` untuk file JPG bernama berdasarkan nama obyek.
5. Verifikasi tampilan pada `index.php` (gambar disajikan lewat `serve_image.php`).

Memverifikasi file lewat URL
- Contoh: `http://localhost/pantai-istambul/serve_image.php?file=pantai_putri_01.jpg`

Rollback & pemulihan
- Jika sesuatu tidak diinginkan: kembalikan file backup dan restore database.

Debugging cepat
- Periksa error PHP di `C:\xampp\apache\logs\error.log`.
- Pastikan GD aktif: buat file `phpinfo.php` dan cek `gd` section.
- Cek izin folder target jika file tidak tersimpan.

Lint PHP (di mesin pengembangan dengan PHP CLI)

```powershell
# contoh
C:\xampp\php\php.exe -l "c:\xampp\htdocs\pantai-istambul\add_place.php"
```

Pertanyaan/opsi selanjutnya
- Saya bisa menjalankan migrasi untuk Anda (butuh session admin; saya dapat memberikan kode CLI mode jika Anda setuju untuk menjalankan tanpa login).
- Saya dapat meningkatkan cropper (rasio tetap, zoom, rotasi) atau membuat thumbnail otomatis.

Hubungi saya dengan pilihan berikut: jalankan migrasi sekarang / uji upload sekarang / perbaiki cropper / buatkan CLI-safe migrasi.
