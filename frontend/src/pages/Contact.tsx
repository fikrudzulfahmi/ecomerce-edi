import { Mail, MapPin, MessageCircle, Phone, Clock } from 'lucide-react'
import { LegalPage } from '../components/layout/LegalPage'
import { useStoreProfile } from '../api/store'

const WA_TEMPLATE = 'Halo, saya ingin bertanya tentang pesanan di toko Anda.'

export function Contact() {
  const { data: store, isLoading } = useStoreProfile()

  const waNumber = (store?.whatsapp || '').replace(/[^\d]/g, '')
  const waHref = waNumber ? `https://wa.me/${waNumber}?text=${encodeURIComponent(WA_TEMPLATE)}` : ''

  return (
    <LegalPage
      title="Kontak Kami"
      intro={
        <p>
          Pertanyaan tentang pesanan, pembayaran, atau pengembalian? Hubungi layanan pelanggan {store?.name}. Kami
          membalas maksimal 1 x 24 jam pada hari kerja.
        </p>
      }
    >
      <section className="grid gap-4 sm:grid-cols-2">
        <div className="rounded-2xl border border-cream-darker/60 bg-white p-5 shadow-card">
          <p className="flex items-center gap-2 font-semibold text-ink">
            <Mail className="h-4 w-4 text-navy" /> Email
          </p>
          {isLoading ? (
            <p className="mt-2 text-ink-muted">Memuat…</p>
          ) : store?.email ? (
            <a className="mt-2 inline-block break-all" href={`mailto:${store.email}`}>
              {store.email}
            </a>
          ) : (
            <p className="mt-2 text-ink-muted">Belum diisi.</p>
          )}
        </div>

        <div className="rounded-2xl border border-cream-darker/60 bg-white p-5 shadow-card">
          <p className="flex items-center gap-2 font-semibold text-ink">
            <Phone className="h-4 w-4 text-navy" /> Telepon
          </p>
          {store?.phone ? (
            <a className="mt-2 inline-block" href={`tel:${store.phone.replace(/\s+/g, '')}`}>
              {store.phone}
            </a>
          ) : (
            <p className="mt-2 text-ink-muted">Belum diisi.</p>
          )}
        </div>

        <div className="rounded-2xl border border-cream-darker/60 bg-white p-5 shadow-card">
          <p className="flex items-center gap-2 font-semibold text-ink">
            <MessageCircle className="h-4 w-4 text-navy" /> WhatsApp
          </p>
          {waHref ? (
            <a className="mt-2 inline-block" href={waHref} target="_blank" rel="noopener noreferrer">
              {store?.whatsapp}
            </a>
          ) : (
            <p className="mt-2 text-ink-muted">Belum diisi.</p>
          )}
        </div>

        <div className="rounded-2xl border border-cream-darker/60 bg-white p-5 shadow-card">
          <p className="flex items-center gap-2 font-semibold text-ink">
            <Clock className="h-4 w-4 text-navy" /> Jam Layanan
          </p>
          <p className="mt-2">{store?.hours || 'Senin–Sabtu, 08.00–17.00 WIB'}</p>
        </div>
      </section>

      <section className="rounded-2xl border border-cream-darker/60 bg-white p-5 shadow-card">
        <p className="flex items-center gap-2 font-semibold text-ink">
          <MapPin className="h-4 w-4 text-navy" /> Alamat Usaha
        </p>
        {store?.address ? (
          <p className="mt-2 whitespace-pre-line">{store.address}</p>
        ) : (
          <p className="mt-2 text-ink-muted">Belum diisi.</p>
        )}
      </section>

      <section>
        <h2>Informasi yang perlu disertakan</h2>
        <ul>
          <li>Nomor pesanan (contoh: ORD-20261201-XXXX) bila terkait transaksi.</li>
          <li>Alamat email terdaftar pada akun.</li>
          <li>Tangkapan layar atau foto bila melaporkan kendala pembayaran atau kerusakan barang.</li>
        </ul>
      </section>
    </LegalPage>
  )
}
