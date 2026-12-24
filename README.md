# Exora Installer

Membuat proyek [Exora](https://github.com/Ex-Lord-Ryu/Exora-Framework) baru dengan satu perintah.

```bash
composer global require exora/installer   # sekali saja
exora new toko-saya
```

Semua pertanyaan (bahasa, jenis proyek, database, mode ketat, Git) dijawab
sebelum ada yang diunduh.

```bash
exora new toko-saya --preset=web --db=mysql --lang=id --create-db --git --vibe -n
```

Butuh PHP 8.3+ dan Composer 2. Mode ketat, `--create-db`, dan pilihan bahasa
butuh `exora/exora` 1.4 atau lebih baru.

## `exora` tidak dikenali

Folder bin global Composer harus ada di `PATH`. Lihat letaknya:

```bash
composer global config bin-dir --absolute
```

Di Windows biasanya `%APPDATA%\Composer\vendor\bin`: tambahkan lewat
"Edit environment variables", lalu buka terminal baru.

## English

`composer global require exora/installer`, then `exora new my-app`. Add
`--lang=en` for English messages, and see `exora --help` for all options.

## Lisensi

[MIT](LICENSE)
