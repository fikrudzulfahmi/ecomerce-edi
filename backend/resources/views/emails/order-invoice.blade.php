{{-- Invoice pesanan: dipakai email otomatis dan kirim ulang dari admin. --}}
<!doctype html>
<html lang="id">
<body style="margin:0;padding:24px;background:#f7f4ee;font-family:Arial,Helvetica,sans-serif;color:#1f2933;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:640px;margin:0 auto;background:#ffffff;border:1px solid #e7e0d4;border-radius:8px;">
    <tr>
      <td style="padding:24px 24px 8px;">
        <h1 style="margin:0;font-size:20px;">{{ $store['name'] }}</h1>
        @if ($store['address'])
          <p style="margin:6px 0 0;font-size:12px;color:#6b7280;">{{ $store['address'] }}</p>
        @endif
        @if ($store['phone'] || $store['email'])
          <p style="margin:2px 0 0;font-size:12px;color:#6b7280;">
            {{ $store['phone'] }}{{ $store['phone'] && $store['email'] ? ' · ' : '' }}{{ $store['email'] }}
          </p>
        @endif
      </td>
    </tr>

    <tr>
      <td style="padding:16px 24px;">
        <h2 style="margin:0 0 4px;font-size:16px;">Invoice {{ $order->code }}</h2>
        <p style="margin:0;font-size:12px;color:#6b7280;">
          Tanggal: {{ $order->created_at?->translatedFormat('d F Y H:i') }} WIB
        </p>

        <p style="margin:16px 0 4px;font-size:13px;font-weight:bold;">Dikirim ke</p>
        <p style="margin:0;font-size:13px;">
          {{ ($order->address_snapshot ?? [])['recipient'] ?? '-' }} · {{ ($order->address_snapshot ?? [])['phone'] ?? '-' }}<br>
          {{ ($order->address_snapshot ?? [])['detail'] ?? '' }}, {{ ($order->address_snapshot ?? [])['district'] ?? '' }},
          {{ ($order->address_snapshot ?? [])['city'] ?? '' }}, {{ ($order->address_snapshot ?? [])['province'] ?? '' }}
          {{ ($order->address_snapshot ?? [])['postal_code'] ?? '' }}
        </p>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:16px;border-collapse:collapse;font-size:13px;">
          <thead>
            <tr style="background:#f3efe6;text-align:left;">
              <th style="padding:8px;border-bottom:1px solid #e7e0d4;">Produk</th>
              <th style="padding:8px;border-bottom:1px solid #e7e0d4;text-align:center;">Qty</th>
              <th style="padding:8px;border-bottom:1px solid #e7e0d4;text-align:right;">Harga</th>
              <th style="padding:8px;border-bottom:1px solid #e7e0d4;text-align:right;">Subtotal</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($order->items as $item)
              <tr>
                <td style="padding:8px;border-bottom:1px solid #f0ece3;">{{ $item->name_snapshot }}</td>
                <td style="padding:8px;border-bottom:1px solid #f0ece3;text-align:center;">{{ $item->qty }}</td>
                <td style="padding:8px;border-bottom:1px solid #f0ece3;text-align:right;">Rp {{ number_format($item->price_snapshot, 0, ',', '.') }}</td>
                <td style="padding:8px;border-bottom:1px solid #f0ece3;text-align:right;">Rp {{ number_format($item->price_snapshot * $item->qty, 0, ',', '.') }}</td>
              </tr>
            @endforeach
          </tbody>
        </table>

        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:12px;font-size:13px;">
          <tr>
            <td style="padding:4px 0;">Subtotal</td>
            <td style="padding:4px 0;text-align:right;">Rp {{ number_format($order->subtotal, 0, ',', '.') }}</td>
          </tr>
          <tr>
            <td style="padding:4px 0;">Ongkos kirim</td>
            <td style="padding:4px 0;text-align:right;">Rp {{ number_format($order->shipping_cost, 0, ',', '.') }}</td>
          </tr>
          @if ($order->handling_fee > 0)
            <tr>
              <td style="padding:4px 0;">Biaya penanganan</td>
              <td style="padding:4px 0;text-align:right;">Rp {{ number_format($order->handling_fee, 0, ',', '.') }}</td>
            </tr>
          @endif
          @if ($order->discount_amount > 0)
            <tr>
              <td style="padding:4px 0;">Diskon{{ $order->voucher_code ? ' ('.$order->voucher_code.')' : '' }}</td>
              <td style="padding:4px 0;text-align:right;">- Rp {{ number_format($order->discount_amount, 0, ',', '.') }}</td>
            </tr>
          @endif
          <tr>
            <td style="padding:8px 0;border-top:1px solid #e7e0d4;font-weight:bold;">Total</td>
            <td style="padding:8px 0;border-top:1px solid #e7e0d4;text-align:right;font-weight:bold;">
              Rp {{ number_format($order->total, 0, ',', '.') }}
            </td>
          </tr>
        </table>

        <p style="margin:16px 0 0;font-size:12px;color:#6b7280;">
          Status pembayaran: {{ $order->payment?->status === 'paid' ? 'Lunas' : ucfirst((string) $order->payment?->status) }}
          @if ($order->shipment?->awb)
            <br>Resi: {{ $order->shipment->awb }} ({{ $order->shipment->courier }})
          @endif
        </p>
      </td>
    </tr>

    <tr>
      <td style="padding:16px 24px 24px;font-size:11px;color:#9ca3af;">
        Invoice ini dibuat otomatis oleh {{ $store['name'] }}. Simpan sebagai bukti pembelian.
      </td>
    </tr>
  </table>
</body>
</html>
