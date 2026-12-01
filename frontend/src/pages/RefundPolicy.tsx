import { Link } from 'react-router-dom'
import { LegalPage } from '../components/layout/LegalPage'
import { useStoreProfile } from '../api/store'

export function RefundPolicy() {
  const { data: store } = useStoreProfile()
  const days = store?.refund_days ?? 7

  return (
    <LegalPage
      title="Kebijakan Pengembalian & Refund"
      intro={
        <p>
          Kami ingin setiap pesanan sampai dalam kondisi baik. Bila ada masalah, ajukan pengembalian dalam{' '}
          <strong>{days} hari kalender</strong> sejak paket diterima.
        </p>
      }
    >
      <section>
        <h2>1. Produk yang dapat dikembalikan</h2>
        <ul>
          <li>Barang rusak akibat pengiriman (penyok, sobek, basah, halaman hilang).</li>
          <li>Barang tidak sesuai pesanan (judul, edisi, atau jumlah berbeda).</li>
          <li>Paket tidak diterima meski status kurir menyatakan terkirim, setelah konfirmasi ke kurir.</li>
        </ul>
      </section>

      <section>
        <h2>2. Syarat pengajuan</h2>
        <ul>
          <li>Pengajuan maksimal {days} hari kalender sejak tanggal terima.</li>
          <li>Sertakan nomor pesanan, foto/video bukti, dan penjelasan singkat masalah.</li>
          <li>Barang dalam kondisi belum dipakai, kecuali kerusakan yang memang terjadi sebelum diterima.</li>
          <li>Kelengkapan bawaan (segel, bonus, kemasan) disertakan bila ada.</li>
        </ul>
      </section>

      <section>
        <h2>3. Produk digital</h2>
        <p>
          E-book dan produk digital lain tidak dapat dikembalikan setelah tautan unduhan aktif, kecuali berkas rusak
          atau tidak dapat diakses dan kami tidak dapat memperbaikinya. Untuk kasus tersebut, kami kirim ulang berkas
          atau mengembalikan dana penuh.
        </p>
      </section>

      <section>
        <h2>4. Proses dan waktu</h2>
        <ul>
          <li>Pengajuan diperiksa maksimal 2 hari kerja setelah dokumen lengkap.</li>
          <li>Bila disetujui, dana dikembalikan ke rekening bank atas nama pembeli dalam 3–7 hari kerja.</li>
          <li>Biaya pengiriman pengembalian ditanggung toko bila kesalahan berasal dari kami.</li>
          <li>Refund diproses melalui transfer bank manual; pembayaran awal lewat Virtual Account atau QRIS tidak
            dikenai potongan tambahan.</li>
        </ul>
      </section>

      <section>
        <h2>5. Pembatalan pesanan</h2>
        <p>
          Pesanan yang belum dibayar dapat dibatalkan sendiri dari halaman Detail Pesanan. Pesanan yang sudah dibayar
          dan belum dikirim dapat dibatalkan lewat layanan pelanggan; dana dikembalikan penuh.
        </p>
      </section>

      <section>
        <h2>6. Cara mengajukan</h2>
        <p>
          Kirim email ke{' '}
          <a href={`mailto:${store?.email || ''}`}>{store?.email || 'email layanan pelanggan'}</a> atau hubungi{' '}
          <Link to="/kontak">halaman kontak</Link> dengan subjek &ldquo;Refund - Nomor Pesanan&rdquo;. Sertakan nomor
          pesanan dan bukti pendukung.
        </p>
      </section>
    </LegalPage>
  )
}
