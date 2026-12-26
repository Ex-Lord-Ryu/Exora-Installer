# Changelog

Semua perubahan penting dicatat di file ini.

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
