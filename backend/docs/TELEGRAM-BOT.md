# Bot Telegram: notifikasi pesanan + buat resi dari chat

Bot ini mengirim pesan ke admin saat ada pesanan baru, dan bisa membuat resi
langsung dari chat tanpa membuka panel admin.

## Yang dikirim ke Telegram

| Kejadian | Pesan |
| --- | --- |
| Pembayaran diterima | Ringkasan pesanan + tombol **Buat Resi** dan **Lihat** |
| Resi terbit | Kode pesanan + nomor resi + kurir |
| Status pesanan berubah | Kode, judul perubahan, status baru (admin maupun kurir) |

Perintah di chat:

- `/pesanan` — daftar pesanan yang belum punya resi (maks 5), masing-masing dengan tombol **Buat Resi**.
- `/start` — bantuan.

Tombol **Buat Resi** memanggil alur yang sama dengan panel admin, termasuk
pesan error asli dari Mengantar (mis. `Invalid courier`).

## 1. Buat bot

1. Buka [@BotFather](https://t.me/BotFather) → `/newbot` → ikuti instruksi.
2. Simpan token (`123456:ABC-DEF...`).
3. Buka chat bot yang baru dibuat, klik **Start** (wajib, agar bot boleh mengirim pesan).

## 2. Ambil chat ID

- Kirim pesan ke [@userinfobot](https://t.me/userinfobot), atau
- Buka `https://api.telegram.org/bot<TOKEN>/getUpdates` setelah mengirim pesan ke bot, lihat `message.chat.id`.

Untuk grup: tambahkan bot ke grup, kirim pesan, lalu ambil `chat.id` grup
(negatif, mis. `-1001234567890`).

## 3. Isi env di hosting

Tambahkan di `backend/.env`:

```dotenv
TELEGRAM_BOT_TOKEN=123456:ABC-DEF...
TELEGRAM_ADMIN_CHAT_ID=123456789
# boleh lebih dari satu, pisah koma: 111,222
TELEGRAM_WEBHOOK_SECRET=string-acak-panjang
```

Buat secret acak, misalnya:

```bash
php -r "echo bin2hex(random_bytes(24));"
```

`TELEGRAM_WEBHOOK_SECRET` **wajib**. Tanpa secret, endpoint webhook menolak
semua request (401) agar tidak ada orang lain yang bisa memicu pembuatan resi.

## 4. Pasang webhook

```bash
php artisan config:clear
php artisan config:cache
php artisan telegram:webhook          # daftarkan URL + secret ke Telegram
php artisan telegram:webhook --info   # cek status
```

URL webhook yang dipasang: `{APP_URL}/api/v1/telegram/webhook`.

Hapus webhook: `php artisan telegram:webhook --delete`.

> Hostinger shared hosting tidak bisa polling, jadi mode webhook yang dipakai.
> Pastikan `APP_URL` di `.env` = `https://api-store.edisjournal.my.id`.

## 5. Uji

1. Kirim `/start` ke bot → harus dibalas bantuan.
2. Kirim `/pesanan` → daftar pesanan tanpa resi + tombol **Buat Resi**.
3. Klik **Buat Resi** → balasan berisi nomor resi, dan pesanan pindah ke status Diproses.
4. Lakukan pembayaran uji → notifikasi "Pesanan baru dibayar" masuk otomatis.

## Catatan keamanan

- Hanya `chat.id` yang ada di `TELEGRAM_ADMIN_CHAT_ID` yang bisa memakai perintah dan tombol.
- Webhook diverifikasi lewat header `X-Telegram-Bot-Api-Secret-Token`.
- Token bot dan secret hanya ada di `.env` hosting, tidak pernah masuk repo.
- Jika token bocor: `/revoke` di BotFather, ganti `TELEGRAM_BOT_TOKEN`, lalu jalankan ulang `php artisan telegram:webhook`.
