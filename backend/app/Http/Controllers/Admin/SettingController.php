<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\StoreProfileController;
use App\Models\Setting;
use App\Services\Shipping\CourierCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingController
{
    private const STORE_KEYS = [
        'store_name',
        'store_tagline',
        'store_email',
        'store_phone',
        'store_whatsapp',
        'store_address',
        'store_hours',
        'store_refund_days',
    ];

    public function index(): JsonResponse
    {
        $data = [
            'handling_fee' => (int) Setting::get('handling_fee', 0),
        ];

        foreach (self::STORE_KEYS as $key) {
            $data[$key] = (string) Setting::get($key, StoreProfileController::DEFAULTS[$key] ?? '');
        }

        $data['store_refund_days'] = (int) ($data['store_refund_days'] ?: StoreProfileController::DEFAULTS['store_refund_days']);
        $data['enabled_couriers'] = CourierCatalog::enabledCodes();
        $data['available_couriers'] = CourierCatalog::available();

        return response()->json(['data' => $data]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'handling_fee' => ['sometimes', 'integer', 'min:0'],
            'store_name' => ['sometimes', 'string', 'max:120'],
            'store_tagline' => ['sometimes', 'string', 'max:160'],
            'store_email' => ['sometimes', 'nullable', 'email', 'max:120'],
            'store_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'store_whatsapp' => ['sometimes', 'nullable', 'string', 'max:40'],
            'store_address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'store_hours' => ['sometimes', 'nullable', 'string', 'max:120'],
            'store_refund_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'enabled_couriers' => ['sometimes', 'array', 'min:1'],
            'enabled_couriers.*' => ['string', Rule::in(CourierCatalog::availableCodes())],
        ]);

        if (array_key_exists('enabled_couriers', $data)) {
            CourierCatalog::saveEnabled($data['enabled_couriers']);
            unset($data['enabled_couriers']);
        }

        foreach ($data as $key => $value) {
            Setting::set($key, (string) ($value ?? ''));
        }

        return $this->index();
    }
}
