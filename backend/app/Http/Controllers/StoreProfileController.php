<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Setting;
use Illuminate\Http\JsonResponse;

/**
 * Profil toko untuk halaman publik (FAQ, kebijakan refund, S&K, kontak).
 * Publik — hanya memuat data kontak yang memang dipampang di footer.
 */
class StoreProfileController
{
    public const DEFAULTS = [
        'store_name' => "Edi's Journal Store",
        'store_tagline' => 'Toko buku, alat tulis & merchandise online.',
        'store_email' => '',
        'store_phone' => '',
        'store_whatsapp' => '',
        'store_address' => '',
        'store_hours' => 'Senin–Sabtu, 08.00–17.00 WIB',
        'store_refund_days' => '7',
    ];

    public function __invoke(): JsonResponse
    {
        $data = [];

        foreach (self::DEFAULTS as $key => $default) {
            $value = Setting::get($key, $default);
            $data[str_replace('store_', '', $key)] = $value === null ? $default : (string) $value;
        }

        $data['refund_days'] = (int) ($data['refund_days'] ?: 7);

        return response()->json(['data' => $data]);
    }
}
