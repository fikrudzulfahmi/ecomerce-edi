<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Exceptions\BusinessException;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Support\Carbon;

class MengantarProvider implements ShippingProviderInterface
{
    public function __construct(private readonly MengantarClient $client) {}

    public function getOptions(ShippingDestination $destination, int $weightGram): array
    {
        $originId = $this->originId();
        $destinationId = $this->resolveDestinationId($destination);
        $weightKg = max(0.1, $weightGram / 1000);

        $estimates = $this->client->estimateAll($originId, $destinationId, $weightKg);

        $options = [];
        foreach ($this->couriers() as $courier) {
            $est = $estimates[$courier] ?? null;
            if (! $est || ($est['unsupported'] ?? false)) {
                continue;
            }

            $options[] = new ShippingOption(
                courier: $courier,
                service: 'REG',
                cost: (int) round((float) ($est['price'] ?? 0)),
                estimate: $est['estimatedDate'] ?? $est['estimate_delivery'] ?? null,
            );
        }

        if ($options === []) {
            throw new BusinessException('Tidak ada kurir tersedia untuk tujuan ini.');
        }

        return $options;
    }

    /**
     * Buat resi (AWB) asli di Mengantar untuk order yang sudah dibayar.
     * Dipakai admin (Fase 9). Order harus memuat relasi items.product.
     *
     * @return array{awb: ?string, order_id: ?string, batch: ?string, is_paid: bool}
     */
    public function createShipment(Order $order): array
    {
        $order->loadMissing('items.product', 'shipment');

        $shipment = $order->shipment;
        if (! $shipment || ! $shipment->courier) {
            throw new BusinessException('Kurir pengiriman belum ditentukan.');
        }

        $destination = $this->destinationFromOrder($order);

        $payload = [
            'courier' => $this->normalizeCourier($shipment->courier),
            'pickup' => [
                'type' => 'scheduledPickup',
                'volume' => 'volumeMotor',
                'address_id' => $this->pickupAddressId(),
                'time_id' => $this->pickupTimeId(),
            ],
            'orders' => [$this->orderPayload($order, $destination)],
        ];

        $created = $this->client->createOrder($payload);
        $first = $created[0] ?? [];

        if ($first === []) {
            throw new BusinessException('Gagal membuat resi di Mengantar.');
        }

        return [
            'awb' => $first['cnote_no'] ?? null,
            'order_id' => $first['ORDER_ID'] ?? $first['_id'] ?? null,
            'batch' => $first['batch'] ?? null,
            'is_paid' => (bool) ($first['isPaid'] ?? false),
        ];
    }

    public function getStatus(string $trackingId): array
    {
        $order = $this->client->getOrderByTracking($trackingId);

        return [
            'status' => $order['status'] ?? null,
            'history' => $order['history'] ?? [],
        ];
    }

    private function orderPayload(Order $order, ShippingDestination $destination): array
    {
        $address = $order->address_snapshot;

        $payload = [
            'customerAddress' => trim(implode(', ', array_filter([
                $address['detail'] ?? '',
                $address['district'] ?? '',
                $address['city'] ?? '',
                $address['province'] ?? '',
            ])), ' ,'),
            'customerName' => $address['recipient'] ?? '',
            'customerAddressDataId' => $this->resolveDestinationId($destination),
            'customerPhone' => $address['phone'] ?? '',
            'parcelContent' => $order->items->pluck('name_snapshot')->implode(', '),
            'weight' => max(0.1, $this->orderWeight($order) / 1000),
            'quantity' => $order->items->sum('qty'),
        ];

        if ($order->payment_method?->value === 'cod') {
            $payload['COD'] = $order->total;
        } else {
            $payload['goodsValue'] = $order->total;
        }

        return $payload;
    }

    private function destinationFromOrder(Order $order): ShippingDestination
    {
        $address = $order->address_snapshot;

        return new ShippingDestination(
            province: $address['province'] ?? '',
            city: $address['city'] ?? '',
            district: $address['district'] ?? '',
            postalCode: $address['postal_code'] ?? '',
        );
    }

    /**
     * Ringkasan prasyarat resi, dipakai pada pesan error agar admin tahu
     * bagian mana yang belum siap tanpa membuka log server.
     */
    public function describe(Order $order): string
    {
        $order->loadMissing('items.product', 'shipment');

        $address = $order->address_snapshot ?? [];

        $parts = [
            'shipment='.($order->shipment ? 'ada' : 'TIDAK ADA'),
            'kurir='.($order->shipment?->courier ?: 'KOSONG'),
            'alamat='.($address !== [] ? 'ada' : 'TIDAK ADA'),
        ];

        foreach (['recipient', 'phone', 'detail', 'district', 'city', 'province'] as $field) {
            if (($address[$field] ?? '') === '') {
                $parts[] = "alamat.{$field}=KOSONG";
            }
        }

        $parts[] = 'berat='.(int) $this->orderWeight($order).'g';

        return implode(', ', $parts);
    }

    /**
     * Uji seluruh prasyarat pembuatan resi untuk satu order tanpa membuat resi.
     *
     * @return array<string, mixed>
     */
    public function preflight(Order $order): array
    {
        $order->loadMissing('items.product', 'shipment');

        $address = $order->address_snapshot ?? [];
        $destination = $this->destinationFromOrder($order);

        $checks = [
            'order' => $order->code,
            'status' => $order->status?->value,
            'shipment' => $order->shipment !== null,
            'courier' => $order->shipment?->courier,
            'weight_gram' => (int) $this->orderWeight($order),
            'missing_address_fields' => array_values(array_filter(
                ['recipient', 'phone', 'detail', 'district', 'city', 'province'],
                static fn (string $field) => (string) ($address[$field] ?? '') === '',
            )),
        ];

        $checks['pickup_time_sample'] = $this->client->getTimes()[0] ?? null;

        foreach ([
            'origin_id' => fn () => $this->originId(),
            'pickup_address_id' => fn () => $this->pickupAddressId(),
            'pickup_time_id' => fn () => $this->pickupTimeId(),
            'destination_id' => fn () => $this->resolveDestinationId($destination),
        ] as $key => $resolve) {
            try {
                $checks[$key] = $resolve();
            } catch (\Throwable $e) {
                $checks[$key] = 'GAGAL: '.$e->getMessage();
            }
        }

        try {
            $estimates = $this->client->estimateAll(
                (string) $checks['origin_id'],
                (string) $checks['destination_id'],
                max(0.1, $this->orderWeight($order) / 1000),
            );
            $checks['estimate_couriers'] = array_keys($estimates);
        } catch (\Throwable $e) {
            $checks['estimate_error'] = $e->getMessage();
        }

        return $checks;
    }

    /**
     * Ambil slot jadwal yang masih bisa dipakai (minimal 90 menit dari sekarang).
     * Mengantar tetap menyimpan slot lama yang sudah lewat; memakainya membuat
     * pembuatan resi ditolak.
     *
     * @param  array<int, array<string, mixed>>  $slots
     * @return array<string, mixed>|null
     */
    private function usableTime(array $slots): ?array
    {
        $minimum = now()->addMinutes(90);

        foreach ($slots as $slot) {
            $at = $this->slotStart($slot);

            if ($at === null || $at->greaterThanOrEqualTo($minimum)) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $slot
     */
    private function slotStart(array $slot): ?Carbon
    {
        $date = $slot['date'] ?? '';
        $time = (string) ($slot['time'] ?? '');

        if ($date === '' || $time === '') {
            return null;
        }

        // Mengantar mengirim tanggal sebagai epoch milidetik, mis. 1796238000000.
        if (is_numeric($date)) {
            try {
                [$hour, $minute] = array_pad(explode(':', $time), 2, '00');

                return Carbon::createFromTimestampMs((int) $date)
                    ->setTime((int) $hour, (int) $minute);
            } catch (\Throwable) {
                return null;
            }
        }

        foreach (['m-d-Y H:i', 'd-m-Y H:i', 'Y-m-d H:i'] as $format) {
            try {
                return Carbon::createFromFormat($format, "{$date} {$time}");
            } catch (\Throwable) {
                continue;
            }
        }

        return null;
    }

    private function orderWeight(Order $order): float
    {
        return (float) $order->items->reduce(
            fn ($carry, $item) => $carry + ($item->qty * ($item->product?->weight_gram ?? 0)),
            0,
        );
    }

    private function resolveDestinationId(ShippingDestination $destination): string
    {
        $candidates = [];
        foreach ($destination->searchKeywords() as $keyword) {
            $candidates = $this->client->searchAddress($keyword);
            if ($candidates !== []) {
                break;
            }
        }

        $match = $this->bestMatch($candidates, $destination);

        if (! $match) {
            throw new BusinessException('Alamat tujuan tidak ditemukan di Mengantar.');
        }

        return (string) $match['_id'];
    }

    private function bestMatch(array $candidates, ShippingDestination $destination): ?array
    {
        $norm = fn ($v) => strtoupper((string) $v);

        foreach ($candidates as $c) {
            $districtOk = $norm($c['DISTRICT_NAME'] ?? '') === $norm($destination->district);
            $cityOk = $norm($c['CITY_NAME'] ?? '') === $norm($destination->city);
            if ($districtOk && $cityOk) {
                return $c;
            }
        }

        foreach ($candidates as $c) {
            if ($norm($c['CITY_NAME'] ?? '') === $norm($destination->city)) {
                return $c;
            }
        }

        return $candidates[0] ?? null;
    }

    private function originId(): string
    {
        if ($id = config('mengantar.origin_id')) {
            return $id;
        }

        $address = $this->client->getAddresses()[0] ?? null;
        if (! $address) {
            throw new BusinessException('Alamat asal (gudang) belum diatur di Mengantar.');
        }

        return (string) ($address['PICKUP_AUTOFILL'] ?? '');
    }

    private function pickupAddressId(): string
    {
        if ($id = config('mengantar.pickup_address_id')) {
            return $id;
        }

        $address = $this->client->getAddresses()[0] ?? null;

        if (! $address && config('mengantar.sandbox')) {
            $address = $this->createSandboxPickupAddress();
        }

        if (! $address) {
            throw new BusinessException('Alamat pickup belum diatur di Mengantar.');
        }

        return (string) ($address['_id'] ?? '');
    }

    /**
     * Akun sandbox baru tidak punya alamat pickup. Buat otomatis dari
     * profil toko supaya uji coba bisa langsung jalan.
     *
     * @return array<string, mixed>|null
     */
    private function createSandboxPickupAddress(): ?array
    {
        $street = trim((string) Setting::get('store_address', ''));
        $name = trim((string) Setting::get('store_name', 'Toko'));
        $phone = trim((string) Setting::get('store_phone', ''));
        $keyword = $street !== '' ? $street : $name;

        if ($keyword === '') {
            return null;
        }

        $matches = $this->client->searchAddress($keyword);
        $area = $matches[0] ?? null;

        if (! $area) {
            return null;
        }

        return $this->client->createAddress([
            'PICKUP_NAME' => $name !== '' ? $name : 'Gudang',
            'PICKUP_PIC' => $name !== '' ? $name : 'Admin',
            'PICKUP_PIC_PHONE' => $phone !== '' ? $phone : '081200000000',
            'PICKUP_ADDRESS' => $street !== '' ? $street : (string) ($area['full_autofill'] ?? $name),
            'PICKUP_AUTOFILL' => (string) ($area['_id'] ?? ''),
        ]);
    }

    private function pickupTimeId(): string
    {
        if ($id = config('mengantar.pickup_time_id')) {
            return $id;
        }

        $time = $this->usableTime($this->client->getTimes());

        if (! $time) {
            $time = $this->schedulePickupTime();
        }

        if (! $time) {
            throw new BusinessException('Jadwal pickup belum diatur di Mengantar.');
        }

        return (string) ($time['_id'] ?? $time['time_id'] ?? '');
    }

    /**
     * Mengantar tidak menyediakan jadwal pickup default: /time kosong sampai
     * kita sendiri mendaftarkannya. Buat slot berikutnya (minimal 90 menit
     * dari sekarang, jam kerja 09:00–18:00) supaya pembuatan resi tidak gagal.
     */
    private function schedulePickupTime(): ?array
    {
        $slot = $this->nextPickupSlot();

        $created = $this->client->createTime(
            $this->pickupAddressId(),
            $slot['date'],
            $slot['time'],
        );

        if ($created === []) {
            // Sebagian respons hanya mengembalikan success tanpa data;
            // ambil ulang daftar jadwal agar time_id tetap didapat.
            $reloaded = $this->client->getTimes()[0] ?? null;

            return $reloaded ?: null;
        }

        // Respons bisa berupa objek slot tunggal atau daftar slot.
        return isset($created['_id']) || isset($created['time_id'])
            ? $created
            : ($created[0] ?? null);
    }

    /**
     * Mengantar hanya menerima jam 09:00–20:00 dan jadwal minimal 90 menit
     * dari sekarang; ambil slot aman berikutnya (150 menit) atau besok 09:00.
     *
     * @return array{date: string, time: string}
     */
    private function nextPickupSlot(): array
    {
        $candidate = now()->addMinutes(150);

        if ((int) $candidate->format('H') > 20) {
            $candidate = now()->addDay()->setTime(9, 0);
        }

        $hour = min(20, max(9, (int) $candidate->format('H')));

        return [
            'date' => $candidate->format('m-d-Y'),
            'time' => sprintf('%02d:00', $hour),
        ];
    }

    private function couriers(): array
    {
        return config('mengantar.couriers', []);
    }

    /**
     * Kode kurir Mengantar case-sensitive. Legasi checkout menyimpan 'SAP'
     * (uppercase) padahal API hanya menerima 'Sap'.
     */
    public function normalizeCourier(string $courier): string
    {
        return match (strtolower($courier)) {
            'sap', 'sap express', 'sap express indonesia' => 'Sap',
            'jne', 'jne express' => 'JNE',
            'jnt', 'j&t', 'j&t express' => 'JT',
            'sicepat' => 'SiCepat',
            'idexpress', 'id express' => 'iDexpress',
            'antera', 'anteraja' => 'anteraja',
            'lion', 'lion parcel' => 'lion',
            'pos', 'pos indonesia' => 'pos',
            'spx', 'shopee express' => 'spx',
            default => $courier,
        };
    }
}
