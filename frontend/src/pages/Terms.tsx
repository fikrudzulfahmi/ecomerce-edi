import { Link } from 'react-router-dom'
import { LegalPage } from '../components/layout/LegalPage'
import { useStoreProfile } from '../api/store'

export function Terms() {
  const { data: store } = useStoreProfile()

  return (
    <LegalPage
      title="Syarat & Ketentuan"
      intro={
        <p>
          Dengan membuat akun atau melakukan pembelian di {store?.name}, Anda menyetujui syarat dan ketentuan di bawah
          ini.
        </p>
      }
    >
      <section>
        <h2>1. Definisi</h2>
        <p>
          &ldquo;Toko&rdquo; adalah {store?.name} yang menjual buku, alat tulis, dan merchandise secara online.
          &ldquo;Pembeli&rdquo; adalah pengguna yang mendaftar dan/atau melakukan pesanan. &ldquo;Pesanan&rdquo; adalah
          transaksi yang dibuat melalui situs ini.
        </p>
      </section>

      <section>
        <h2>2. Akun pembeli</h2>
        <ul>
          <li>Data yang didaftarkan harus benar dan mutakhir.</li>
          <li>Pembeli bertanggung jawab menjaga kerahasiaan kata sandi dan aktivitas pada akunnya.</li>
          <li>Kami dapat menonaktifkan akun yang terbukti melakukan penyalahgunaan, penipuan, atau pemesanan fiktif.</li>
        </ul>
      </section>

      <section>
        <h2>3. Harga dan ketersediaan</h2>
        <ul>
          <li>Harga dinyatakan dalam Rupiah dan dapat berubah tanpa pemberitahuan sebelumnya.</li>
          <li>Harga pada saat pesanan dibuat yang berlaku untuk transaksi tersebut.</li>
          <li>Bila stok habis setelah pembayaran, kami menghubungi pembeli untuk penggantian produk atau pengembalian
            dana penuh.</li>
        </ul>
      </section>

      <section>
        <h2>4. Pembayaran</h2>
        <ul>
          <li>Pembayaran diproses melalui penyedia pembayaran pihak ketiga (iPaymu) dengan metode Virtual Account bank
            dan QRIS.</li>
          <li>Pesanan harus dibayar sebelum batas waktu pada halaman pembayaran; setelah itu pesanan dibatalkan otomatis.</li>
          <li>Kami tidak menyimpan data kartu atau kredensial perbankan pembeli.</li>
        </ul>
      </section>

      <section>
        <h2>5. Pengiriman</h2>
        <ul>
          <li>Pengiriman dilakukan melalui kurir rekanan; estimasi waktu bersifat perkiraan dari pihak kurir.</li>
          <li>Alamat yang salah atau tidak lengkap akibat data pembeli menjadi tanggung jawab pembeli.</li>
          <li>Produk digital dikirim melalui halaman Pustaka, bukan melalui pengiriman fisik.</li>
        </ul>
      </section>

      <section>
        <h2>6. Pengembalian dana</h2>
        <p>
          Ketentuan pengembalian dan refund mengikuti <Link to="/kebijakan-refund">Kebijakan Pengembalian &amp; Refund</Link>.
        </p>
      </section>

      <section>
        <h2>7. Hak kekayaan intelektual</h2>
        <p>
          Seluruh konten situs (teks, gambar, logo, tata letak) dan produk digital dilindungi hak cipta. Pembeli tidak
          boleh memperbanyak, menjual ulang, atau menyebarkan produk digital tanpa izin tertulis.
        </p>
      </section>

      <section>
        <h2>8. Batasan tanggung jawab</h2>
        <p>
          Kami tidak bertanggung jawab atas keterlambatan yang disebabkan force majeure, gangguan penyedia pembayaran,
          atau kesalahan data yang diberikan pembeli. Tanggung jawab kami atas suatu pesanan dibatasi pada nilai pesanan
          tersebut.
        </p>
      </section>

      <section>
        <h2>9. Hukum yang berlaku</h2>
        <p>
          Syarat dan ketentuan ini tunduk pada hukum Republik Indonesia. Sengketa diselesaikan secara musyawarah
          terlebih dahulu.
        </p>
      </section>

      <section>
        <h2>10. Perubahan ketentuan</h2>
        <p>
          Kami dapat memperbarui syarat dan ketentuan ini. Versi terbaru selalu tersedia di halaman ini dengan tanggal
          pembaruan di bagian atas.
        </p>
      </section>
    </LegalPage>
  )
}
