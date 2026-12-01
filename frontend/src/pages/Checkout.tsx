import { useEffect, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Download, MapPin, Ticket, Truck, Wallet } from 'lucide-react'
import { useAddresses, useCart, useCheckout, useShippingOptions } from '../api/hooks'
import { fetchCheckoutMeta, fetchPaymentMethods, previewVoucher, type VoucherPreview } from '../api/checkout'
import { formatRupiah } from '../lib/format'
import { extractErrorMessage } from '../lib/errors'
import { useStoreProfile } from '../api/store'
import { useAuthStore } from '../store/auth'
import type { PaymentChannelOption, PaymentGateway, PaymentMethodType } from '../lib/types'
import { Container } from '../components/layout/Container'
import { Button } from '../components/ui/Button'
import { Alert } from '../components/ui/Alert'
import { Skeleton } from '../components/ui/Skeleton'

export function Checkout() {
  const user = useAuthStore((s) => s.user)
  const navigate = useNavigate()
  const { data: cart, isLoading: loadingCart } = useCart()
  const { data: addresses, isLoading: loadingAddresses } = useAddresses()
  const { data: store } = useStoreProfile()

  const checkoutMutation = useCheckout()

  const [addressId, setAddressId] = useState<number | null>(null)
  const [shipping, setShipping] = useState<string | null>(null)
  const [method, setMethod] = useState<PaymentMethodType>('online')
  const [error, setError] = useState<string | null>(null)
  const [voucherCode, setVoucherCode] = useState('')
  const [voucherPreview, setVoucherPreview] = useState<VoucherPreview | null>(null)
  const [voucherError, setVoucherError] = useState<string | null>(null)
  const [applyingVoucher, setApplyingVoucher] = useState(false)
  const [handlingFee, setHandlingFee] = useState(0)
  const [gateway, setGateway] = useState<PaymentGateway>('ipaymu')
  const [channels, setChannels] = useState<PaymentChannelOption[]>([])
  const [channel, setChannel] = useState<string>('QRIS')
  const [gatewaysEnabled, setGatewaysEnabled] = useState<Record<PaymentGateway, boolean>>({
    ipaymu: true,
    komerce: false,
  })

  const hasPhysical = cart ? cart.items.some((item) => item.product.type !== 'ebook') : true

  const selectedAddress =
    addresses?.find((a) => a.id === addressId) ??
    addresses?.find((a) => a.is_default) ??
    addresses?.[0] ??
    null

  const { data: shippingOptions, isLoading: loadingShipping } = useShippingOptions(
    hasPhysical ? selectedAddress?.id ?? null : null,
  )

  useEffect(() => {
    fetchCheckoutMeta()
      .then((m) => setHandlingFee(m.handling_fee))
      .catch(() => {})
  }, [])

  useEffect(() => {
    fetchPaymentMethods()
      .then((res) => {
        const enabled = {
          ipaymu: res.gateways.ipaymu?.enabled ?? true,
          komerce: res.gateways.komerce?.enabled ?? false,
        }
        setGatewaysEnabled(enabled)
        setChannels(res.data ?? [])

        if (enabled.komerce) {
          setGateway('komerce')
          const preferred = res.data.find((c) => c.code === 'QRIS') ?? res.data[0]
          if (preferred) setChannel(preferred.code)
        }
      })
      .catch(() => {})
  }, [])

  const applyVoucher = async () => {
    const code = voucherCode.trim()
    if (!code) return
    setApplyingVoucher(true)
    setVoucherError(null)
    try {
      const preview = await previewVoucher(code, selectedShipping?.cost ?? 0)
      setVoucherPreview(preview)
    } catch (err) {
      setVoucherPreview(null)
      setVoucherError(extractErrorMessage(err))
    } finally {
      setApplyingVoucher(false)
    }
  }

  if (loadingCart || loadingAddresses) {
    return (
      <Container className="py-10">
        <Skeleton className="h-64" />
      </Container>
    )
  }

  if (!cart || cart.items.length === 0) {
    return (
      <Container className="py-16 text-center">
        <h1 className="text-2xl font-bold">Keranjang kosong</h1>
        <Link to="/products" className="mt-4 inline-block font-semibold text-navy hover:underline">
          Lihat katalog
        </Link>
      </Container>
    )
  }

  const notVerified = !!user && !user.email_verified_at
  const onlineAvailable = gatewaysEnabled.ipaymu || gatewaysEnabled.komerce
  const selectedShipping =
    shippingOptions?.find((o) => `${o.courier}-${o.service}` === shipping) ?? null
  const discount = voucherPreview?.discount_amount ?? 0
  const total = cart.subtotal + (selectedShipping?.cost ?? 0) + handlingFee - discount

  const handleSubmit = async () => {
    setError(null)

    if (method === 'online' && !onlineAvailable) {
      setError('Pembayaran online belum aktif. Pilih Bayar di Tempat atau hubungi penjual.')
      return
    }

    const onlineExtras =
      method === 'online'
        ? {
            payment_gateway: gateway,
            payment_channel: gateway === 'komerce' ? channel : undefined,
          }
        : {}

    if (method === 'online' && gateway === 'komerce') {
      const selected = channels.find((c) => c.code === channel)
      if (selected && total < selected.min_amount) {
        setError(
          `Minimal transaksi ${formatRupiah(selected.min_amount)} untuk ${selected.display_name}.`,
        )
        return
      }
    }

    try {
      if (hasPhysical) {
        if (!selectedAddress) {
          setError('Pilih alamat pengiriman.')
          return
        }
        if (!selectedShipping) {
          setError('Pilih kurir pengiriman.')
          return
        }

        const order = await checkoutMutation.mutateAsync({
          address_id: selectedAddress.id,
          payment_method: method,
          ...onlineExtras,
          courier: selectedShipping.courier,
          service: selectedShipping.service,
          voucher_code: voucherCode.trim() || undefined,
        })
        if (order.payment?.redirect_url) {
          window.location.assign(order.payment.redirect_url)
        } else {
          navigate(`/payment/${order.code}`, { replace: true })
        }
      } else {
        const order = await checkoutMutation.mutateAsync({
          payment_method: 'online',
          ...onlineExtras,
          voucher_code: voucherCode.trim() || undefined,
        })
        if (order.payment?.redirect_url) {
          window.location.assign(order.payment.redirect_url)
        } else {
          navigate(`/payment/${order.code}`, { replace: true })
        }
      }
    } catch (err) {
      setError(extractErrorMessage(err))
    }
  }

  return (
    <Container className="py-10">
      <h1 className="text-2xl font-bold">Checkout</h1>

      {!hasPhysical && (
        <div className="mt-4">
          <Alert variant="info">
            <Download className="mr-2 inline h-4 w-4" />
            Pesanan digital — tanpa alamat & ongkir, bayar online lalu langsung unduh.
          </Alert>
        </div>
      )}

      {notVerified && (
        <div className="mt-4">
          <Alert variant="error">
            Email Anda belum terverifikasi.{' '}
            <Link to="/verify-email?status=sent" className="font-semibold underline">
              Verifikasi sekarang
            </Link>{' '}
            untuk melanjutkan checkout.
          </Alert>
        </div>
      )}

      {error && (
        <div className="mt-4">
          <Alert variant="error">{error}</Alert>
        </div>
      )}

      <div className="mt-6 grid gap-8 lg:grid-cols-[1fr_22rem]">
        <div className="space-y-6">
          {hasPhysical && (
            <section className="rounded-lg border border-cream-darker bg-white p-5">
              <h2 className="flex items-center gap-2 text-lg font-bold">
                <MapPin className="h-5 w-5 text-navy" /> Alamat Pengiriman
              </h2>
              {addresses && addresses.length > 0 ? (
                <div className="mt-4 space-y-2">
                  {addresses.map((a) => (
                    <label
                      key={a.id}
                      className={`flex cursor-pointer items-start gap-3 rounded-md border p-3 ${
                        selectedAddress?.id === a.id ? 'border-navy bg-navy/5' : 'border-cream-darker'
                      }`}
                    >
                      <input
                        type="radio"
                        name="address"
                        checked={selectedAddress?.id === a.id}
                        onChange={() => {
                          setAddressId(a.id)
                          setShipping(null)
                        }}
                        className="mt-1 h-4 w-4 text-navy"
                      />
                      <span className="text-sm">
                        <span className="font-semibold">
                          {a.recipient} <span className="font-normal text-ink-muted">· {a.phone}</span>
                          {a.is_default && (
                            <span className="ml-2 rounded bg-cream-dark px-1.5 py-0.5 text-xs">Utama</span>
                          )}
                        </span>
                        <span className="block text-ink-muted">
                          {a.detail}, {a.district}, {a.city}, {a.province} {a.postal_code}
                        </span>
                      </span>
                    </label>
                  ))}
                  <Link to="/addresses" className="inline-block text-sm font-semibold text-navy hover:underline">
                    + Kelola alamat
                  </Link>
                </div>
              ) : (
                <p className="mt-2 text-sm text-ink-muted">
                  Belum ada alamat.{' '}
                  <Link to="/addresses" className="font-semibold text-navy hover:underline">
                    Tambahkan alamat
                  </Link>
                  .
                </p>
              )}
            </section>
          )}

          {hasPhysical && (
            <section className="rounded-lg border border-cream-darker bg-white p-5">
              <h2 className="flex items-center gap-2 text-lg font-bold">
                <Truck className="h-5 w-5 text-navy" /> Kurir Pengiriman
              </h2>
              {loadingShipping ? (
                <Skeleton className="mt-4 h-16" />
              ) : (
                <div className="mt-4 space-y-2">
                  {shippingOptions?.map((o) => {
                    const key = `${o.courier}-${o.service}`
                    return (
                      <label
                        key={key}
                        className={`flex cursor-pointer items-center justify-between rounded-md border p-3 ${
                          shipping === key ? 'border-navy bg-navy/5' : 'border-cream-darker'
                        }`}
                      >
                        <span className="flex items-center gap-3 text-sm">
                          <input
                            type="radio"
                            name="shipping"
                            checked={shipping === key}
                            onChange={() => setShipping(key)}
                            className="h-4 w-4 text-navy"
                          />
                          <span className="font-semibold">{o.courier}</span>
                          <span className="text-ink-muted">{o.service}</span>
                          {o.estimate && <span className="text-xs text-ink-muted">· {o.estimate}</span>}
                        </span>
                        <span className="text-sm font-semibold">{formatRupiah(o.cost)}</span>
                      </label>
                    )
                  })}
                </div>
              )}
            </section>
          )}

          <section className="rounded-lg border border-cream-darker bg-white p-5">
            <h2 className="flex items-center gap-2 text-lg font-bold">
              <Wallet className="h-5 w-5 text-navy" /> Metode Pembayaran
            </h2>
            <div className="mt-4 space-y-2">
              <label
                className={`flex cursor-pointer items-center justify-between rounded-md border p-3 ${
                  method === 'online' ? 'border-navy bg-navy/5' : 'border-cream-darker'
                } ${onlineAvailable ? '' : 'cursor-not-allowed opacity-60'}`}
              >
                <span className="flex items-center gap-3 text-sm">
                  <input
                    type="radio"
                    name="method"
                    checked={method === 'online'}
                    onChange={() => setMethod('online')}
                    disabled={!onlineAvailable}
                    className="h-4 w-4 text-navy"
                  />
                  <span className="font-semibold">Bayar Online</span>
                  <span className="text-ink-muted">
                    {!onlineAvailable
                      ? 'belum aktif'
                      : gatewaysEnabled.komerce && gatewaysEnabled.ipaymu
                        ? 'VA / QRIS (Komerce · iPaymu)'
                        : gatewaysEnabled.komerce
                          ? 'VA Bank / QRIS (Komerce)'
                          : 'VA / QRIS / e-Wallet (iPaymu)'}
                  </span>
                </span>
              </label>

              {!onlineAvailable && (
                <p className="ml-7 rounded-md bg-amber-50 p-2 text-xs text-amber-800">
                  Pembayaran online belum aktif. Gunakan Bayar di Tempat (bila tersedia) atau hubungi{' '}
                  {store?.whatsapp || store?.phone ? (
                    <a
                      href={`https://wa.me/${(store.whatsapp || store.phone).replace(/[^0-9]/g, '')}`}
                      className="font-semibold underline"
                    >
                      penjual
                    </a>
                  ) : (
                    'penjual'
                  )}
                  .
                </p>
              )}

              {method === 'online' && (
                <div className="ml-7 space-y-3 rounded-md border border-cream-darker bg-cream-light/60 p-3">
                  <div className="space-y-2">
                    {gatewaysEnabled.komerce && (
                      <label className="flex cursor-pointer items-center gap-2 text-sm">
                        <input
                          type="radio"
                          name="gateway"
                          checked={gateway === 'komerce'}
                          onChange={() => setGateway('komerce')}
                          className="h-4 w-4 text-navy"
                        />
                        <span className="font-semibold">Komerce</span>
                        <span className="text-xs text-ink-muted">Virtual Account & QRIS</span>
                      </label>
                    )}
                    {gatewaysEnabled.ipaymu && (
                      <label className="flex cursor-pointer items-center gap-2 text-sm">
                        <input
                          type="radio"
                          name="gateway"
                          checked={gateway === 'ipaymu'}
                          onChange={() => setGateway('ipaymu')}
                          className="h-4 w-4 text-navy"
                        />
                        <span className="font-semibold">iPaymu</span>
                        <span className="text-xs text-ink-muted">VA / QRIS / e-Wallet</span>
                      </label>
                    )}
                  </div>

                  {gateway === 'komerce' && channels.length > 0 && (
                    <div>
                      <label className="text-xs font-semibold text-ink-muted" htmlFor="payment-channel">
                        Pilih bank / QRIS
                      </label>
                      <select
                        id="payment-channel"
                        value={channel}
                        onChange={(e) => setChannel(e.target.value)}
                        className="mt-1 w-full rounded-md border border-cream-darker bg-white px-3 py-2 text-sm focus:border-navy focus:outline-none"
                      >
                        {channels.map((c) => (
                          <option
                            key={`${c.payment_type}-${c.code}`}
                            value={c.code}
                            disabled={total < c.min_amount}
                          >
                            {c.display_name}
                            {c.min_amount > 0 ? ` · min ${formatRupiah(c.min_amount)}` : ''}
                          </option>
                        ))}
                      </select>
                    </div>
                  )}
                </div>
              )}
              {hasPhysical && (
                <label
                  className={`flex cursor-pointer items-center justify-between rounded-md border p-3 ${
                    method === 'cod' ? 'border-navy bg-navy/5' : 'border-cream-darker'
                  }`}
                >
                  <span className="flex items-center gap-3 text-sm">
                    <input
                      type="radio"
                      name="method"
                      checked={method === 'cod'}
                      onChange={() => setMethod('cod')}
                      className="h-4 w-4 text-navy"
                    />
                    <span className="font-semibold">COD</span>
                    <span className="text-ink-muted">Bayar di tempat</span>
                  </span>
                </label>
              )}
            </div>
          </section>

          <section className="rounded-lg border border-cream-darker bg-white p-5">
            <h2 className="flex items-center gap-2 text-lg font-bold">
              <Ticket className="h-5 w-5 text-navy" /> Voucher
            </h2>
            <div className="mt-4 flex gap-2">
              <input
                value={voucherCode}
                onChange={(e) => setVoucherCode(e.target.value)}
                placeholder="Masukkan kode voucher"
                className="flex-1 rounded-md border border-cream-darker px-3 py-2 text-sm focus:border-navy focus:outline-none"
              />
              <button
                type="button"
                onClick={applyVoucher}
                disabled={applyingVoucher}
                className="rounded-md bg-navy px-4 py-2 text-sm font-semibold text-white transition hover:bg-navy-dark disabled:opacity-50"
              >
                Terapkan
              </button>
            </div>
            {voucherError && <p className="mt-2 text-xs text-red-600">{voucherError}</p>}
            {voucherPreview && (
              <p className="mt-2 text-xs text-green-700">
                ✓ {voucherPreview.voucher.name} diterapkan (−{formatRupiah(voucherPreview.discount_amount)})
              </p>
            )}
          </section>
        </div>

        <aside className="h-fit rounded-lg border border-cream-darker bg-white p-5">
          <h2 className="text-lg font-bold">Ringkasan Pesanan</h2>
          <div className="mt-4 space-y-2 text-sm">
            {cart.items.map((item) => (
              <div key={item.id} className="flex justify-between gap-3">
                <span className="text-ink-muted">
                  {item.product.name} × {item.qty}
                  {item.product.type === 'ebook' && (
                    <span className="ml-1 rounded bg-blue-100 px-1.5 py-0.5 text-xs text-blue-700">E-Book</span>
                  )}
                </span>
                <span>{formatRupiah(item.subtotal)}</span>
              </div>
            ))}
            <div className="flex justify-between border-t pt-2">
              <span className="text-ink-muted">Subtotal</span>
              <span>{formatRupiah(cart.subtotal)}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-ink-muted">Ongkir</span>
              <span>{!hasPhysical ? 'Gratis' : selectedShipping ? formatRupiah(selectedShipping.cost) : '—'}</span>
            </div>
            <div className="flex justify-between">
              <span className="text-ink-muted">Biaya penanganan</span>
              <span>{formatRupiah(handlingFee)}</span>
            </div>
            {discount > 0 && (
              <div className="flex justify-between text-green-700">
                <span>Voucher</span>
                <span>−{formatRupiah(discount)}</span>
              </div>
            )}
            <div className="flex justify-between border-t pt-2 text-base font-bold">
              <span>Total</span>
              <span className="text-orange-dark">{formatRupiah(total)}</span>
            </div>
          </div>
          <Button
            className="mt-4 w-full"
            onClick={handleSubmit}
            loading={checkoutMutation.isPending}
            disabled={notVerified}
          >
            {hasPhysical
              ? method === 'online'
                ? 'Buat Pesanan & Bayar'
                : 'Buat Pesanan (COD)'
              : 'Beli & Bayar'}
          </Button>
        </aside>
      </div>
    </Container>
  )
}
