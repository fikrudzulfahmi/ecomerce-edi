# Komerce Payment (VA Bank + QRIS)

Gateway tambahan di samping iPaymu. Pembeli memilih gateway di halaman checkout;
pilihan disimpan per order sehingga order lama tetap sinkron ke gateway asalnya.

## Konfigurasi

`.env` backend:

```dotenv
KOMERCE_BASE_URL=https://api-sandbox.collaborator.komerce.id/user
KOMERCE_API_KEY=            # x-api-key dari dashboard Collaborator
KOMERCE_CALLBACK_URL=       # kosong = {APP_URL}/api/v1/webhooks/komerce
KOMERCE_CALLBACK_API_KEY=   # secret HMAC; kosong = turunan APP_KEY
KOMERCE_EXPIRY_SECONDS=7200 # minimum 3600 (syarat Komerce)
KOMERCE_DEFAULT_CHANNEL=QRIS
```

Produksi: ganti `KOMERCE_BASE_URL` ke `https://api.collaborator.komerce.id/user`.

Kanal VA yang aktif mengikuti respons `GET /api/v1/user/methods`, jadi tidak perlu
mendaftar bank satu per satu di kode.

## Alur

1. `GET /api/v1/payment-methods` — daftar kanal (QRIS + VA bank) dan status gateway.
2. `POST /api/v1/checkout` dengan `payment_gateway=komerce` + `payment_channel=BCA|BNI|MANDIRI|QRIS`.
   Kanal divalidasi terhadap daftar metode Komerce sebelum order dibuat.
3. Backend memanggil `POST /api/v1/user/payment/create`, menyimpan `payment_id`,
   `va_number` / `qr_string`, dan `payment_url` bila ada.
4. Halaman pembayaran menampilkan nomor VA atau kode QRIS + tombol cek status.
5. Callback masuk ke `POST /api/v1/webhooks/komerce`, diverifikasi HMAC-SHA256
   atas raw body dengan header `X-Callback-Api-Key`, lalu status dicek ulang ke API.
6. Tombol "Cek Status Pembayaran" memanggil `POST /api/v1/orders/{code}/payment/sync`.

## Catatan teknis

- Item payload wajib berjumlah persis `amount` dan tidak boleh berharga negatif;
  diskon disebar proporsional ke baris item (`KomercePaymentProvider::buildItems`).
- Minimum nominal: VA Rp 10.000, QRIS Rp 1.000 (bisa diubah di `config/komerce.php`).
- `payment_id` berformat `KPAY-xxxx/KM/yyyy` sehingga wajib URL-encode saat dipakai
  di path status.
- Callback yang gagal diproses dibalas HTTP 500 supaya Komerce mengirim ulang.
- Daftar metode di-cache 1 jam (`komerce:payment-methods`).

## Verifikasi

```bash
php artisan test --filter KomercePaymentTest   # 7 tes, Http::fake
```
