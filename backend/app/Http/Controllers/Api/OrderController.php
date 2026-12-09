<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BusinessException;
use App\Http\Resources\OrderResource;
use App\Services\Order\OrderService;
use App\Services\Shipping\OrderTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderTrackingService $tracking,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orders = $request->user()->orders()
            ->with(['items.product', 'payment', 'shipment'])
            ->latest()
            ->paginate(10);

        return response()->json([
            'data' => OrderResource::collection($orders->items()),
            'meta' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'per_page' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function show(Request $request, string $code): JsonResponse
    {
        $order = $request->user()->orders()
            ->where('code', $code)
            ->with(['items.product', 'payment', 'shipment', 'events'])
            ->firstOrFail();

        $order->backfillTimeline();

        return response()->json([
            'data' => new OrderResource($order->fresh(['items.product', 'payment', 'shipment', 'events'])),
        ]);
    }

    public function cancel(Request $request, string $code): JsonResponse
    {
        $order = $request->user()->orders()->where('code', $code)->firstOrFail();
        $this->orderService->cancel($order);

        return response()->json([
            'data' => new OrderResource($order->load(['items.product', 'payment', 'shipment', 'events'])),
        ]);
    }

    /**
     * Pembeli menandai paket sudah diterima. Ini yang memindahkan status ke
     * DELIVERED (online) atau COD_COMPLETED (bayar di tempat).
     */
    public function confirmReceipt(Request $request, string $code): JsonResponse
    {
        $order = $request->user()->orders()
            ->where('code', $code)
            ->with('shipment')
            ->firstOrFail();

        $allowed = $order->payment_method === PaymentMethod::Cod
            ? [OrderStatus::CodPending, OrderStatus::Processing, OrderStatus::Shipped]
            : [OrderStatus::Shipped];

        if (! in_array($order->status, $allowed, true)) {
            throw new BusinessException('Pesanan belum dalam status dikirim.');
        }

        $isCod = $order->payment_method === PaymentMethod::Cod;

        $order->update(['status' => $isCod ? OrderStatus::CodCompleted : OrderStatus::Delivered]);

        if ($order->shipment) {
            $order->shipment->update(['status' => 'delivered']);
        }

        $order->logEvent(
            $isCod ? 'Pesanan selesai (COD)' : 'Pesanan diterima',
            $isCod
                ? 'Pembeli mengonfirmasi paket diterima dan pembayaran sudah dilakukan.'
                : 'Pembeli mengonfirmasi paket sudah diterima.',
        );

        return response()->json([
            'data' => new OrderResource($order->load(['items.product', 'payment', 'shipment', 'events'])),
        ]);
    }

    /**
     * Posisi paket terkini dari kurir. Data disimpan 10 menit agar API kurir
     * tidak dipanggil berulang setiap halaman dibuka; `?refresh=1` memaksa.
     */
    public function tracking(Request $request, string $code): JsonResponse
    {
        $order = $request->user()->orders()
            ->where('code', $code)
            ->with(['shipment', 'events'])
            ->firstOrFail();

        if (! $order->shipment?->awb) {
            throw new BusinessException('Resi belum tersedia. Pesanan belum dikirim.');
        }

        $cached = $order->shipment->tracking;

        if (! $request->boolean('refresh') && is_array($cached) && isset($cached['fetched_at'])) {
            $age = (int) now()->diffInMinutes($cached['fetched_at'], true);

            if ($age < 10) {
                return response()->json(['data' => $cached]);
            }
        }

        $tracking = $this->tracking->refresh($order);

        return response()->json([
            'data' => $tracking,
            'order' => new OrderResource($order->fresh(['shipment', 'events'])),
        ]);
    }
}
