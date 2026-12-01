<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'user_id',
        'status',
        'subtotal',
        'shipping_cost',
        'handling_fee',
        'voucher_id',
        'voucher_code',
        'discount_amount',
        'total',
        'payment_method',
        'payment_gateway',
        'payment_channel',
        'address_snapshot',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'subtotal' => 'integer',
            'shipping_cost' => 'integer',
            'handling_fee' => 'integer',
            'discount_amount' => 'integer',
            'total' => 'integer',
            'address_snapshot' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(Shipment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('created_at');
    }

    /**
     * Catat satu langkah riwayat pesanan. Idempoten terhadap status yang sama
     * agar callback ganda tidak menampilkan baris dobel.
     *
     * @param  array<string, mixed>  $meta
     */
    public function logEvent(string $title, ?string $description = null, ?OrderStatus $status = null, array $meta = []): OrderEvent
    {
        $status ??= $this->status;

        if ($status !== null) {
            $exists = $this->events()
                ->where('status', $status->value)
                ->where('title', $title)
                ->exists();

            if ($exists) {
                return $this->events()->where('status', $status->value)->where('title', $title)->latest('id')->first();
            }
        }

        return $this->events()->create([
            'status' => $status?->value,
            'title' => $title,
            'description' => $description,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    /**
     * Isi riwayat untuk pesanan lama yang dibuat sebelum fitur timeline ada.
     * Hanya jalan saat belum ada event sama sekali, jadi tidak menimpa data asli.
     */
    public function backfillTimeline(): void
    {
        if ($this->events()->exists()) {
            return;
        }

        $rows = [[
            'title' => 'Pesanan dibuat',
            'description' => 'Pesanan tercatat di sistem.',
            'status' => OrderStatus::PendingPayment->value,
            'at' => $this->created_at,
        ]];

        $this->loadMissing(['payment', 'shipment']);

        if ($paidAt = $this->payment?->paid_at) {
            $rows[] = [
                'title' => 'Pembayaran diterima',
                'description' => 'Pembayaran berhasil dikonfirmasi.',
                'status' => OrderStatus::Paid->value,
                'at' => $paidAt,
            ];
        }

        if ($this->shipment?->awb) {
            $rows[] = [
                'title' => 'Pesanan dikirim',
                'description' => "Nomor resi {$this->shipment->awb}.",
                'status' => OrderStatus::Shipped->value,
                'at' => $this->shipment->created_at,
            ];
        }

        if (in_array($this->status, [OrderStatus::Delivered, OrderStatus::CodCompleted], true)) {
            $rows[] = [
                'title' => $this->status === OrderStatus::CodCompleted ? 'Pesanan selesai (COD)' : 'Pesanan diterima',
                'description' => 'Paket sudah sampai ke pembeli.',
                'status' => $this->status->value,
                'at' => $this->updated_at,
            ];
        }

        foreach ($rows as $row) {
            $this->events()->create([
                'status' => $row['status'],
                'title' => $row['title'],
                'description' => $row['description'],
                'created_at' => $row['at'] ?? now(),
            ]);
        }
    }

    public function isPaidForDownload(): bool
    {
        if ($this->payment_method === PaymentMethod::Cod) {
            return $this->status === OrderStatus::CodCompleted;
        }

        return in_array($this->status, [
            OrderStatus::Paid,
            OrderStatus::Processing,
            OrderStatus::Shipped,
            OrderStatus::Delivered,
        ], true);
    }
}
