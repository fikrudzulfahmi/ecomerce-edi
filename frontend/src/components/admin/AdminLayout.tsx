import { useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import {
  LayoutDashboard,
  ListTree,
  LogOut,
  Megaphone,
  Menu,
  MessageCircle,
  Package,
  Settings,
  ShoppingBag,
  Store,
  Ticket,
  X,
} from 'lucide-react'
import { useAuthStore } from '../../store/auth'

const links = [
  { to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true },
  { to: '/admin/products', label: 'Produk', icon: Package },
  { to: '/admin/categories', label: 'Kategori', icon: ListTree },
  { to: '/admin/orders', label: 'Pesanan', icon: ShoppingBag },
  { to: '/admin/vouchers', label: 'Voucher', icon: Ticket },
  { to: '/admin/banners', label: 'Banner', icon: Megaphone },
  { to: '/admin/chat', label: 'Pesan', icon: MessageCircle },
  { to: '/admin/settings', label: 'Pengaturan', icon: Settings },
]

const primaryMobileLinks = [
  { to: '/admin', label: 'Dashboard', icon: LayoutDashboard, end: true },
  { to: '/admin/products', label: 'Produk', icon: Package },
  { to: '/admin/orders', label: 'Pesanan', icon: ShoppingBag },
  { to: '/admin/chat', label: 'Pesan', icon: MessageCircle },
]

const moreMobileLinks = [
  { to: '/admin/categories', label: 'Kategori', icon: ListTree },
  { to: '/admin/vouchers', label: 'Voucher', icon: Ticket },
  { to: '/admin/banners', label: 'Banner', icon: Megaphone },
  { to: '/admin/settings', label: 'Pengaturan', icon: Settings },
]

export function AdminLayout() {
  const user = useAuthStore((s) => s.user)
  const logout = useAuthStore((s) => s.logout)
  const location = useLocation()
  const [moreOpen, setMoreOpen] = useState(false)

  const isMoreActive = moreMobileLinks.some((item) => location.pathname.startsWith(item.to))

  return (
    <div className="flex min-h-screen flex-col bg-cream-dark/50 md:flex-row">
      {/* Header ringkas khusus mobile */}
      <header className="sticky top-0 z-30 flex items-center justify-between border-b border-cream-darker bg-white px-4 py-3 md:hidden print:hidden">
        <div className="min-w-0">
          <p className="truncate text-sm font-bold text-navy">Edi&apos;s Store · Panel Admin</p>
        </div>
        <Link
          to="/"
          className="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-cream-darker px-3 py-1 text-xs font-medium text-navy transition hover:bg-cream-dark"
        >
          <Store className="h-3.5 w-3.5" />
          Lihat Toko
        </Link>
      </header>

      {/* Sidebar desktop */}
      <aside className="hidden w-60 shrink-0 flex-col border-r border-cream-darker bg-white md:flex">
        <div className="border-b border-cream-darker p-5">
          <p className="text-lg font-bold text-navy">Edi&apos;s Store</p>
          <p className="mt-0.5 text-xs text-ink-muted">Panel Admin · {user?.name}</p>
        </div>

        <nav className="flex-1 space-y-1 p-3">
          {links.map(({ to, label, icon: Icon, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              className={({ isActive }) =>
                `flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium transition ${
                  isActive ? 'bg-navy text-white' : 'text-ink-muted hover:bg-cream-dark'
                }`
              }
            >
              <Icon className="h-4 w-4" /> {label}
            </NavLink>
          ))}
        </nav>

        <div className="space-y-1 border-t border-cream-darker p-3">
          <Link
            to="/"
            className="flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-ink-muted transition hover:bg-cream-dark"
          >
            <Store className="h-4 w-4" /> Lihat Toko
          </Link>
          <button
            onClick={logout}
            className="flex w-full items-center gap-3 rounded-md px-3 py-2 text-sm font-medium text-red-600 transition hover:bg-red-50"
          >
            <LogOut className="h-4 w-4" /> Keluar
          </button>
        </div>
      </aside>

      <main className="min-w-0 flex-1 p-4 pb-24 md:p-8 md:pb-8">
        <Outlet />
      </main>

      {/* Sheet menu "Lainnya" untuk mobile */}
      {moreOpen && (
        <div className="fixed inset-0 z-40 md:hidden print:hidden">
          <button
            type="button"
            aria-label="Tutup menu"
            onClick={() => setMoreOpen(false)}
            className="absolute inset-0 bg-black/40"
          />
          <div className="absolute inset-x-0 bottom-16 rounded-t-2xl border-t border-cream-darker bg-white p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] shadow-glow">
            <div className="mb-3 flex items-center justify-between">
              <p className="text-sm font-bold text-navy">Menu Lainnya</p>
              <button
                type="button"
                onClick={() => setMoreOpen(false)}
                aria-label="Tutup"
                className="rounded-full p-1 text-ink-muted hover:bg-cream-dark"
              >
                <X className="h-4 w-4" />
              </button>
            </div>
            <div className="grid grid-cols-2 gap-2">
              {moreMobileLinks.map(({ to, label, icon: Icon }) => (
                <NavLink
                  key={to}
                  to={to}
                  onClick={() => setMoreOpen(false)}
                  className={({ isActive }) =>
                    `flex items-center gap-2.5 rounded-xl border px-3 py-2.5 text-sm font-medium transition ${
                      isActive
                        ? 'border-navy bg-navy text-white'
                        : 'border-cream-darker text-ink hover:bg-cream-dark'
                    }`
                  }
                >
                  <Icon className="h-4 w-4 shrink-0" />
                  <span>{label}</span>
                </NavLink>
              ))}
            </div>
            <div className="mt-3 grid grid-cols-2 gap-2 border-t border-cream-darker pt-3">
              <Link
                to="/"
                onClick={() => setMoreOpen(false)}
                className="flex items-center justify-center gap-2 rounded-xl border border-cream-darker px-3 py-2.5 text-sm font-medium text-ink transition hover:bg-cream-dark"
              >
                <Store className="h-4 w-4" />
                <span>Lihat Toko</span>
              </Link>
              <button
                type="button"
                onClick={() => {
                  setMoreOpen(false)
                  void logout()
                }}
                className="flex items-center justify-center gap-2 rounded-xl border border-red-200 px-3 py-2.5 text-sm font-medium text-red-600 transition hover:bg-red-50"
              >
                <LogOut className="h-4 w-4" />
                <span>Keluar</span>
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Bottom navigation khusus mobile */}
      <nav
        aria-label="Navigasi admin bawah"
        className="fixed inset-x-0 bottom-0 z-50 border-t border-cream-darker bg-white/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-2px_10px_rgba(0,0,0,0.06)] backdrop-blur-md md:hidden print:hidden"
      >
        <div className="grid h-16 grid-cols-5">
          {primaryMobileLinks.map(({ to, label, icon: Icon, end }) => (
            <NavLink
              key={to}
              to={to}
              end={end}
              onClick={() => setMoreOpen(false)}
              className={({ isActive }) =>
                `relative flex flex-col items-center justify-center gap-1 text-[11px] transition ${
                  isActive ? 'font-semibold text-navy' : 'text-ink-muted hover:text-navy'
                }`
              }
            >
              {({ isActive }) => (
                <>
                  {isActive && (
                    <span className="absolute top-0 h-0.5 w-8 rounded-full bg-navy" aria-hidden="true" />
                  )}
                  <Icon className="h-5 w-5" />
                  <span>{label}</span>
                </>
              )}
            </NavLink>
          ))}
          <button
            type="button"
            onClick={() => setMoreOpen((prev) => !prev)}
            className={`relative flex flex-col items-center justify-center gap-1 text-[11px] transition ${
              moreOpen || isMoreActive ? 'font-semibold text-navy' : 'text-ink-muted hover:text-navy'
            }`}
          >
            {(moreOpen || isMoreActive) && (
              <span className="absolute top-0 h-0.5 w-8 rounded-full bg-navy" aria-hidden="true" />
            )}
            {moreOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
            <span>Lainnya</span>
          </button>
        </div>
      </nav>
    </div>
  )
}
