import { Link } from 'react-router-dom'
import { LegalPage } from '../components/layout/LegalPage'
import { useStoreProfile } from '../api/store'

const ITEMS: { q: string; a: string }[] = [
  {
    q: 'Bagaimana cara memesan?',
    a: 'Pilih produk, masukkan ke keranjang, lalu lanjut ke checkout. Isi alamat pengiriman, pilih kurir, pilih metode pembayaran, kemudian selesaikan pembayaran sebelum batas waktu yang tertera di halaman pembayaran.',
  },
  {
    q: 'Metode pembayaran apa saja yang tersedia?',
    a: 'Pembayaran online diproses lewat iPaymu: Virtual Account bank (BCA, BNI, BRI, Mandiri, BSI, Permata, CIMB, Danamon, BNC, SMBC) dan QRIS. Nominal yang dibayar sama dengan total pesanan; biaya gateway ditanggung toko.',
  },
  {
    q: 'Berapa lama pesanan diproses?',
    a: 'Pesanan diproses pada hari kerja setelah pembayaran terverifikasi. Pesanan sebelum pukul 15.00 WIB dikirim di hari yang sama, setelah itu dikirim pada hari kerja berikutnya.',
  },
  {
    q: 'Bagaimana cara melacak pengiriman?',
    a: 'Nomor resi muncul di halaman Detail Pesanan setelah paket diserahkan ke kurir. Anda juga menerima notifikasi email bila alamat email sudah diverifikasi.',
  },
  {
    q: 'Apakah produk digital bisa diunduh langsung?',
    a: 'Ya. E-book dan produk digital lain tersedia di menu Pustaka setelah pembayaran berhasil. Tautan unduhan berlaku 24 jam dan bisa dibuat ulang dari halaman Pustaka.',
  },
  {
    q: 'Bisakah mengubah atau membatalkan pesanan?',
    a: 'Pesanan yang belum dibayar bisa dibatalkan dari halaman Detail Pesanan. Setelah pembayaran masuk dan pesanan diproses, perubahan hanya bisa dilakukan lewat layanan pelanggan.',
  },
  {
    q: 'Bagaimana bila barang yang diterima rusak atau tidak sesuai?',
    a: 'Hubungi layanan pelanggan dalam 2 x 24 jam sejak paket diterima, sertakan nomor pesanan dan foto barang. Kami akan mengganti atau mengembalikan dana sesuai kebijakan pengembalian.',
  },
  {
    q: 'Apakah harga sudah termasuk pajak?',
    a: 'Harga yang tampil adalah harga produk. Biaya pengiriman dan biaya penanganan (bila ada) dihitung terpisah dan ditampilkan pada ringkasan checkout sebelum pembayaran.',
  },
]

export function Faq() {
  const { data: store } = useStoreProfile()

  return (
    <LegalPage
      title="Pertanyaan yang Sering Diajukan"
      intro={
        <p>
          Belum menemukan jawaban? Hubungi kami di{' '}
          <Link to="/kontak">halaman kontak</Link> — kami balas maksimal 1 x 24 jam pada hari kerja.
        </p>
      }
    >
      <div className="space-y-5">
        {ITEMS.map((item) => (
          <section key={item.q} className="rounded-2xl border border-cream-darker/60 bg-white p-5 shadow-card">
            <h2 className="text-base font-bold text-ink">{item.q}</h2>
            <p className="mt-2">{item.a}</p>
          </section>
        ))}
      </div>

      <p className="text-xs text-ink-muted">
        Layanan pelanggan {store?.name}: {store?.hours}
      </p>
    </LegalPage>
  )
}
