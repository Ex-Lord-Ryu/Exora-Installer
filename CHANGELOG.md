# Changelog

Semua perubahan penting dicatat di file ini.

## [1.1.0] - 2026-12-26

### Diubah

- Tampilan: logo, pertanyaan berwarna, satu baris bertitik per langkah dengan
  lamanya, dan ringkasan di
  akhir. Pesan Composer hanya muncul bila gagal atau dengan `-v`.
- Pilihan bisa digeser dengan tombol panah; di Windows lewat PowerShell, dengan
  daftar bernomor sebagai cadangan.
- Tanpa warna bila bukan terminal atau `NO_COLOR` diisi.

## [1.0.1] - 2026-12-26

### Diubah

- Database cukup dipilih; host, port, user, dan password tidak ditanyakan lagi. Detailnya ditanya `exora install` hanya bila koneksi gagal.
- Migrate ditanyakan (`--migrate`, `--no-migrate`).
- `--db-host`, `--db-port`, `--db-name`, `--db-user`.

### Diperbaiki

- Pesan `Deprecated` dari paket Composer global lain saat menjalankan `exora`.

## [1.0.0] - 2026-12-24

### Ditambah

- `exora new`: bertanya, mengunduh `exora/app`, lalu menyiapkannya dengan jawaban tersebut.
