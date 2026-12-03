import { Link, useParams } from 'react-router-dom'
import { ArrowLeft, Printer } from 'lucide-react'
import { useOrder } from '../api/hooks'
import { useStoreProfile } from '../api/store'
import { formatRupiah } from '../lib/format'
import { orderStatusLabel } from '../lib/order-status'
import { Container } from '../components/layout/Container'
import { Button } from '../components/ui/Button'
import { Skeleton } from '../components/ui/Skeleton'

const PAYMENT_LABELS: Record<string, string> = {
  gdc: 'Transfer / Virtual Account',
  cod: 'Bayar di Tempat (COD)',
  online: 'Pembayaran Online',
}

export function Invoice() {
  const { code = '' } = useParams()
  const { data: order, isLoading } = useOrder(code)
  const { data: store } = useStoreProfile()

  if (isLoading) {
    return (
      <Container className="py-10">
        <Skeleton className="h-64" />
      </Container>
    )
  }

  if (!order) {
    return (
      <Container className="py-16 text-center">
        <h1 className="text-2xl font-bold">Pesanan tidak ditemukan</h1>
      </Container>
    )
  }

  return (
    <Container className="py-10">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3 print:hidden">
        <Link to={`/orders/${order.code}`} className="inline-flex items-center gap-1 text-sm text-ink-muted hover:text-ink">
          <ArrowLeft className="h-4 w-4" /> Kembali ke pesanan
        </Link>
        <Button onClick={() => window.print()}>
          <Printer className="h-4 w-4" /> Cetak / Simpan PDF
        </Button>
      </div>

      <div id="invoice-sheet" className="mx-auto max-w-3xl rounded-lg border border-cream-darker bg-white p-8 shadow-card print:border-0 print:shadow-none">
        <div className="flex flex-wrap items-start justify-between gap-4 border-b border-cream-darker pb-5">
          <div>
            <h1 className="text-xl font-bold">{store?.name}</h1>
            {store?.address && <p className="mt-1 max-w-xs text-xs text-ink-muted">{store.address}</p>}
            {(store?.phone || store?.email) && (
              <p className="mt-1 text-xs text-ink-muted">
                {store.phone}
                {store.phone && store.email ? ' · ' : ''}
                {store.email}
              </p>
            )}
          </div>
          <div className="text-right">
            <p className="text-lg font-bold">INVOICE</p>
            <p className="font-mono text-sm">{order.code}</p>
            <p className="mt-1 text-xs text-ink-muted">
              {new Date(order.created_at).toLocaleString('id-ID')}
            </p>
            <p className="mt-1 text-xs font-medium">{orderStatusLabel(order.status)}</p>
          </div>
        </div>

        <div className="mt-5 grid gap-5 sm:grid-cols-2">
          <div>
            <p className="text-xs font-semibold uppercase tracking-wide text-ink-muted">Ditagihkan kepada</p>
            <p className="mt-1 text-sm font-semibold">{order.address.recipient}</p>
            <p className="text-sm text-ink-muted">{order.address.phone}</p>
            <p className="mt-1 text-sm text-ink-muted">
              {order.address.detail}, {order.address.district}, {order.address.city},{' '}
              {order.address.province} {order.address.postal_code}
            </p>
          </div>
          <div className="sm:text-right">
            <p className="text-xs font-semibold uppercase tracking-wide text-ink-muted">Metode pembayaran</p>
            <p className="mt-1 text-sm">
              {PAYMENT_LABELS[order.payment_method] ?? order.payment_method}
            </p>
            {order.payment_channel && <p className="text-sm text-ink-muted">{order.payment_channel}</p>}
            {order.shipment?.awb && (
              <p className="mt-2 text-sm">
                Resi: <span className="font-mono">{order.shipment.awb}</span>
                <br />
                <span className="text-ink-muted">
                  {order.shipment.courier} {order.shipment.service}
                </span>
              </p>
            )}
          </div>
        </div>

        <table className="mt-6 w-full border-collapse text-sm">
          <thead>
            <tr className="bg-cream text-left">
              <th className="px-2 py-2 font-semibold">Produk</th>
              <th className="px-2 py-2 text-center font-semibold">Qty</th>
              <th className="px-2 py-2 text-right font-semibold">Harga</th>
              <th className="px-2 py-2 text-right font-semibold">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            {order.items.map((item) => (
              <tr key={item.id} className="border-b border-cream-darker">
                <td className="px-2 py-2">{item.name}</td>
                <td className="px-2 py-2 text-center">{item.qty}</td>
                <td className="px-2 py-2 text-right">{formatRupiah(item.price)}</td>
                <td className="px-2 py-2 text-right">{formatRupiah(item.subtotal)}</td>
              </tr>
            ))}
          </tbody>
        </table>

        <div className="mt-4 ml-auto w-full max-w-xs space-y-1 text-sm">
          <div className="flex justify-between">
            <span className="text-ink-muted">Subtotal</span>
            <span>{formatRupiah(order.subtotal)}</span>
          </div>
          <div className="flex justify-between">
            <span className="text-ink-muted">Ongkos kirim</span>
            <span>{formatRupiah(order.shipping_cost)}</span>
          </div>
          {order.handling_fee > 0 && (
            <div className="flex justify-between">
              <span className="text-ink-muted">Biaya penanganan</span>
              <span>{formatRupiah(order.handling_fee)}</span>
            </div>
          )}
          {order.discount_amount > 0 && (
            <div className="flex justify-between">
              <span className="text-ink-muted">
                Diskon{order.voucher_code ? ` (${order.voucher_code})` : ''}
              </span>
              <span>- {formatRupiah(order.discount_amount)}</span>
            </div>
          )}
          <div className="flex justify-between border-t border-cream-darker pt-2 text-base font-bold">
            <span>Total</span>
            <span>{formatRupiah(order.total)}</span>
          </div>
        </div>

        <p className="mt-8 border-t border-cream-darker pt-4 text-xs text-ink-muted">
          Invoice ini dibuat otomatis oleh {store?.name}. Simpan sebagai bukti pembelian.
        </p>
      </div>
    </Container>
  )
}
