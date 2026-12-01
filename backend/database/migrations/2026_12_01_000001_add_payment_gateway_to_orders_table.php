<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Gateway yang dipilih pembeli: ipaymu | komerce (null = PAYMENT_DRIVER).
            $table->string('payment_gateway', 20)->nullable()->after('payment_method');
            // Kode bank (BCA, BNI, ...) atau QRIS untuk gateway Komerce.
            $table->string('payment_channel', 30)->nullable()->after('payment_gateway');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['payment_gateway', 'payment_channel']);
        });
    }
};
