<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\StoreProfileController;
use App\Models\Setting;
use App\Services\Shipping\CourierCatalog;
use App\Services\Telegram\TelegramConfig;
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
        $data['telegram_enabled'] = TelegramConfig::isEnabled();
        $data['telegram_has_token'] = TelegramConfig::botToken() !== '';
        $data['telegram_token_masked'] = TelegramConfig::maskedToken();
        $data['telegram_admin_chat_ids'] = implode(', ', TelegramConfig::adminChatIds());
        $data['telegram_webhook_url'] = TelegramConfig::webhookUrl();
        $data['telegram_webhook_configured'] = TelegramConfig::webhookSecret() !== '';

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
            'telegram_enabled' => ['sometimes', 'boolean'],
            'telegram_bot_token' => ['sometimes', 'nullable', 'string', 'max:255'],
            'telegram_clear_token' => ['sometimes', 'boolean'],
            'telegram_admin_chat_ids' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        if (array_key_exists('enabled_couriers', $data)) {
            CourierCatalog::saveEnabled($data['enabled_couriers']);
            unset($data['enabled_couriers']);
        }

        $telegramKeys = [
            'telegram_enabled',
            'telegram_bot_token',
            'telegram_clear_token',
            'telegram_admin_chat_ids',
        ];
        $telegramInput = array_intersect_key($data, array_flip($telegramKeys));
        if ($telegramInput !== []) {
            TelegramConfig::save($telegramInput);
            foreach ($telegramKeys as $key) {
                unset($data[$key]);
            }
        }

        foreach ($data as $key => $value) {
            Setting::set($key, (string) ($value ?? ''));
        }

        return $this->index();
    }
}
