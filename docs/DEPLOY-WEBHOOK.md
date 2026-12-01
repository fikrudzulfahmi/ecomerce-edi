# Deploy otomatis (GitHub push → hosting)

Setelah file ini ada di hosting, setiap `git push` ke `main` langsung
men-deploy. Tidak perlu klik apa pun di cPanel lagi.

## File yang dipakai

| File | Fungsi |
| --- | --- |
| `backend/public/webhook-deploy.php` | penerima webhook GitHub (HMAC, balas 202, dedupe) |
| `.hosting/deploy.sh` | git fetch/reset → composer → migrate → cache |
| `.hosting/setup.key` | kunci sekali pakai untuk membuat secret webhook |
| `.hosting/webhook.secret` | dibuat otomatis saat setup (tidak masuk git) |
| `.hosting/state/` | log deploy + penanda delivery (tidak masuk git) |

## Urutan sekali saja

1. **Pull repo di hosting** (cPanel → Git Version Control → Update from Remote,
   atau `git pull` di Terminal). Pastikan docroot mengarah ke
   `<repo>/backend/public`.

2. **Buat secret** — buka di browser:

   ```
   https://api-store.edisjournal.my.id/webhook-deploy.php?setup=<isi .hosting/setup.key>
   ```

   Respons `{"status":"secret-created","secret":"..."}`. Salin nilai `secret`.
   File `.hosting/webhook.secret` otomatis dibuat dengan permission 600.
   Membuka URL ini lagi hanya menjawab `already-configured` (secret tidak
   ditampilkan ulang).

3. **Daftarkan webhook di GitHub** — repo → Settings → Webhooks → Add webhook:

   - Payload URL: `https://api-store.edisjournal.my.id/webhook-deploy.php`
   - Content type: `application/json`
   - Secret: nilai dari langkah 2
   - SSL verification: Enable
   - Events: **Just the push event**

4. **Selesai.** GitHub mengirim `ping`; respons harus `{"status":"pong"}`.

## Cek setelah push

```
tail -30 <repo>/.hosting/state/webhook.log
tail -60 <repo>/.hosting/state/deploy.log
cat      <repo>/.hosting/state/last-deploy.json.exit   # 0 = sukses
```

## Perilaku

- Push ke branch selain `main` diabaikan (`202 ignored`).
- Delivery ID yang sama tidak menjalankan deploy dua kali (`200 duplicate`).
- Signature salah → `403`; tanpa signature → `401`.
- Deploy jalan di background, webhook membalas `202` segera supaya GitHub tidak
  timeout (batas delivery ±10 detik).
- `backend/.env` tidak pernah ditimpa; hanya dicadangkan ke `.hosting/state/env.latest`.
- Frontend tidak di-build di hosting (tidak ada Node). Build aset terpisah.

## Troubleshooting

| Gejala | Sebab |
| --- | --- |
| `500 webhook not configured` | langkah 2 belum dijalankan |
| `403 invalid signature` | secret di GitHub ≠ isi `.hosting/webhook.secret` |
| `500 app root not found` | docroot bukan `<repo>/backend/public`; sesuaikan struktur |
| `202 accepted` tapi kode tidak berubah | lihat `deploy.log`, biasanya `git fetch` gagal (repo private butuh credential) |
