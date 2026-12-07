<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Exceptions\BusinessException;
use App\Http\Requests\Admin\ChangeOrderStatusRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\Order\OrderService;
use App\Services\Shipping\MengantarClient;
use App\Services\Shipping\MengantarProvider;
use App\Services\Shipping\OrderTrackingService;
use App\Services\Telegram\OrderNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController
{
    /** Judul riwayat yang dibaca pembeli untuk tiap status. */
    private const STATUS_TITLES = [
        'PAID' => 'Pembayaran diterima',
        'PROCESSING' => 'Pesanan sedang diproses',
        'SHIPPED' => 'Pesanan dikirim',
        'DELIVERED' => 'Pesanan sampai',
        'CANCELLED' => 'Pesanan dibatalkan',
        'EXPIRED' => 'Pesanan kedaluwarsa',
        'COD_PENDING' => 'Menunggu pengiriman (COD)',
        'COD_COMPLETED' => 'Pesanan selesai (COD)',
    ];

    public function __construct(
        private readonly MengantarProvider $shipping,
        private readonly OrderService $orders,
        private readonly OrderTrackingService $tracking,
        private readonly OrderNotifier $notifier,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orders = Order::with(['user', 'items', 'payment', 'shipment'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($q) => $q->where('code', 'like', '%'.$request->string('q').'%'))
            ->latest()
            ->paginate(15);

        return response()->json([
            'data' => OrderResource::collection($orders->items()),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function simulateStatus(Request $request, string $code): JsonResponse
    {
        if (! config('mengantar.sandbox')) {
            throw new BusinessException('Simulasi status hanya tersedia pada mode sandbox Mengantar.');
        }

        $data = $request->validate([
            'status' => ['required', 'string', Rule::in(['ON DELIVERY', 'DELIVERED', 'RTS'])],
        ]);

        $order = Order::where('code', $code)->with('shipment')->firstOrFail();
        $shipment = $order->shipment;

        if (! $shipment?->awb) {
            throw new BusinessException('Resi belum dibuat untuk pesanan ini.');
        }

        $client = app(MengantarClient::class);
        $remote = $client->getOrderByTracking((string) $shipment->awb);
        $remoteId = (string) ($remote['ORDER_ID'] ?? $remote['_id'] ?? '');

        if ($remoteId === '') {
            throw new BusinessException('Order sandbox tidak ditemukan di Mengantar untuk resi '.$shipment->awb.'.');
        }

        $result = $client->simulateStatus($remoteId, $data['status'], $shipment->courier);

        try {
            $this->tracking->refresh($order->fresh('shipment'));
        } catch (BusinessException) {
            // Webhook sandbox tetap akan mengirim update walau refresh gagal.
        }

        return response()->json([
            'data' => [
                'status' => $result['status'] ?? $data['status'],
                'tracking' => $result['trackingNumber'] ?? $shipment->awb,
            ],
            'message' => 'Status sandbox disimulasikan.',
        ]);
    }

    public function sendInvoice(string $code): JsonResponse
    {
        $order = Order::where('code', $code)->with('user')->firstOrFail();

        if (! $order->user?->email) {
            throw new BusinessException('Pembeli tidak punya alamat email.');
        }

        $sent = app(OrderService::class)->sendInvoice($order);

        if (! $sent) {
            throw new BusinessException('Gagal mengirim invoice. Periksa konfigurasi MAIL_* di hosting.');
        }

        return response()->json(['message' => 'Invoice dikirim ke '.$order->user->email]);
    }

    public function show(string $code): JsonResponse
    {
        $order = Order::where('code', $code)
            ->with(['user', 'items.product', 'payment', 'shipment', 'events'])
            ->firstOrFail();

        $order->backfillTimeline();

        return response()->json([
            'data' => new OrderResource($order->fresh(['user', 'items.product', 'payment', 'shipment', 'events'])),
            'meta' => [
                'shipping_mode' => (string) config('mengantar.mode', 'production'),
            ],
        ]);
    }

    public function confirmPayment(string $code): JsonResponse
    {
        $order = Order::where('code', $code)->with('payment')->firstOrFail();

        if ($order->status !== OrderStatus::PendingPayment) {
            throw new BusinessException('Pesanan tidak menunggu pembayaran.');
        }

        $this->orders->markPaid($order, [
            'confirmed_by' => 'admin',
            'confirmed_at' => now()->toIso8601String(),
        ]);

        return response()->json(['data' => new OrderResource($order->fresh(['payment', 'shipment']))]);
    }

    public function createShipment(string $code): JsonResponse
    {
        $order = Order::where('code', $code)
            ->with(['items.product', 'shipment', 'payment'])
            ->firstOrFail();

        $this->orders->shipOrder($order);

        return response()->json(['data' => new OrderResource($order->load(['shipment', 'payment']))]);
    }

    public function changeStatus(ChangeOrderStatusRequest $request, string $code): JsonResponse
    {
        $order = Order::where('code', $code)->firstOrFail();
        $status = OrderStatus::from($request->validated('status'));

        if ($order->status === $status) {
            return response()->json(['data' => new OrderResource($order->load(['shipment', 'payment']))]);
        }

        $order->update(['status' => $status]);
        $title = self::STATUS_TITLES[$status->value] ?? 'Status pesanan diperbarui';
        $order->logEvent($title, 'Diperbarui oleh admin.');

        $this->notifier->statusChanged($order, $title);

        return response()->json(['data' => new OrderResource($order->load(['shipment', 'payment']))]);
    }

    /** Sinkronkan posisi paket manual dari dashboard admin. */
    public function refreshTracking(string $code): JsonResponse
    {
        $order = Order::where('code', $code)->with(['shipment', 'events'])->firstOrFail();
        $tracking = $this->tracking->refresh($order);

        return response()->json([
            'data' => $tracking,
            'order' => new OrderResource($order->fresh(['shipment', 'events'])),
        ]);
    }
}
