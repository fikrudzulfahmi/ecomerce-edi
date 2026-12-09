import { NavLink } from 'react-router-dom'
import { ClipboardList, Home, LayoutGrid, ShoppingCart, User } from 'lucide-react'
import { useAuthStore } from '../../store/auth'
import { useCart } from '../../api/hooks'

interface BottomNavItem {
  to: string
  label: string
  icon: typeof Home
  end?: boolean
  badge?: number
}

export function BottomNav() {
  const user = useAuthStore((s) => s.user)
  const { data: cart } = useCart()
  const cartCount = cart?.total_items ?? 0

  const items: BottomNavItem[] = user
    ? [
        { to: '/', label: 'Beranda', icon: Home, end: true },
        { to: '/products', label: 'Katalog', icon: LayoutGrid },
        { to: '/cart', label: 'Keranjang', icon: ShoppingCart, badge: cartCount },
        { to: '/orders', label: 'Pesanan', icon: ClipboardList },
        { to: '/account', label: 'Akun', icon: User },
      ]
    : [
        { to: '/', label: 'Beranda', icon: Home, end: true },
        { to: '/products', label: 'Katalog', icon: LayoutGrid },
        { to: '/cart', label: 'Keranjang', icon: ShoppingCart, badge: cartCount },
        { to: '/login', label: 'Masuk', icon: User },
      ]

  const gridCols = user ? 'grid-cols-5' : 'grid-cols-4'

  return (
    <nav
      aria-label="Navigasi bawah"
      className="fixed inset-x-0 bottom-0 z-40 border-t border-cream-darker bg-white/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-2px_10px_rgba(0,0,0,0.06)] backdrop-blur-md md:hidden print:hidden"
    >
      <div className={`grid h-16 ${gridCols}`}>
        {items.map(({ to, label, icon: Icon, end, badge }) => (
          <NavLink
            key={to}
            to={to}
            end={end}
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
                <span className="relative">
                  <Icon className="h-5 w-5" />
                  {badge !== undefined && badge > 0 && (
                    <span className="absolute -right-2.5 -top-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-orange px-1 text-[10px] font-bold leading-none text-white">
                      {badge > 99 ? '99+' : badge}
                    </span>
                  )}
                </span>
                <span>{label}</span>
              </>
            )}
          </NavLink>
        ))}
      </div>
    </nav>
  )
}
