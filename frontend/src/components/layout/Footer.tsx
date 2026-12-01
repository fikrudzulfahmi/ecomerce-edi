import { Link } from 'react-router-dom'
import { BookOpen, Mail, MapPin, Phone } from 'lucide-react'
import { Container } from './Container'
import { useStoreProfile } from '../../api/store'

const YEAR = new Date().getFullYear()

export function Footer() {
  const { data: store } = useStoreProfile()

  return (
    <footer className="mt-auto border-t border-cream-darker bg-white">
      <Container className="py-8">
        <div className="grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <p className="flex items-center gap-2 text-lg font-bold text-navy">
              <BookOpen className="h-5 w-5" />
              {store?.name}
            </p>
            <p className="mt-2 text-sm text-ink-muted">{store?.tagline}</p>

            <ul className="mt-3 space-y-1.5 text-sm text-ink-muted">
              {store?.email && (
                <li className="flex items-start gap-2">
                  <Mail className="mt-0.5 h-4 w-4 shrink-0 text-navy" />
                  <a href={`mailto:${store.email}`} className="break-all transition hover:text-navy">
                    {store.email}
                  </a>
                </li>
              )}
              {store?.phone && (
                <li className="flex items-start gap-2">
                  <Phone className="mt-0.5 h-4 w-4 shrink-0 text-navy" />
                  <a href={`tel:${store.phone.replace(/\s+/g, '')}`} className="transition hover:text-navy">
                    {store.phone}
                  </a>
                </li>
              )}
              {store?.address && (
                <li className="flex items-start gap-2">
                  <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-navy" />
                  <span className="whitespace-pre-line">{store.address}</span>
                </li>
              )}
            </ul>
          </div>

          <div>
            <p className="font-semibold text-ink">Belanja</p>
            <ul className="mt-2 space-y-1.5 text-sm text-ink-muted">
              <li>
                <Link to="/products" className="transition hover:text-navy">
                  Katalog
                </Link>
              </li>
              <li>
                <Link to="/products?type=book" className="transition hover:text-navy">
                  Buku
                </Link>
              </li>
              <li>
                <Link to="/library" className="transition hover:text-navy">
                  Pustaka
                </Link>
              </li>
            </ul>
          </div>

          <div>
            <p className="font-semibold text-ink">Bantuan</p>
            <ul className="mt-2 space-y-1.5 text-sm text-ink-muted">
              <li>
                <Link to="/faq" className="transition hover:text-navy">
                  FAQ
                </Link>
              </li>
              <li>
                <Link to="/kebijakan-refund" className="transition hover:text-navy">
                  Kebijakan Refund
                </Link>
              </li>
              <li>
                <Link to="/syarat-ketentuan" className="transition hover:text-navy">
                  Syarat &amp; Ketentuan
                </Link>
              </li>
              <li>
                <Link to="/kontak" className="transition hover:text-navy">
                  Kontak
                </Link>
              </li>
            </ul>
          </div>

          <div>
            <p className="font-semibold text-ink">Akun</p>
            <ul className="mt-2 space-y-1.5 text-sm text-ink-muted">
              <li>
                <Link to="/orders" className="transition hover:text-navy">
                  Pesanan
                </Link>
              </li>
              <li>
                <Link to="/addresses" className="transition hover:text-navy">
                  Alamat
                </Link>
              </li>
              <li>
                <Link to="/cart" className="transition hover:text-navy">
                  Keranjang
                </Link>
              </li>
            </ul>
          </div>
        </div>

        <p className="mt-8 border-t border-cream-darker pt-4 text-xs text-ink-muted">
          © {YEAR} {store?.name} · by Bumi Production
        </p>
      </Container>
    </footer>
  )
}
