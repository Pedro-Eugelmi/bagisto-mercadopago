<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::rename('mercadopago_pix_payments', 'mercadopago_charges');

        Schema::table('mercadopago_charges', function (Blueprint $table) {
            $table->string('method', 20)->default('pix')->after('channel_code');
            $table->string('payment_type', 30)->nullable()->after('status_detail');
            $table->unsignedTinyInteger('installments')->nullable()->after('payment_type');
            $table->string('card_last_four', 4)->nullable()->after('installments');
            $table->decimal('refunded_amount', 12, 4)->default(0)->after('amount');
            $table->unique('order_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('mercadopago_charges', function (Blueprint $table) {
            $table->dropUnique(['order_id']);
            $table->dropColumn(['method', 'payment_type', 'installments', 'card_last_four', 'refunded_amount']);
        });

        Schema::rename('mercadopago_charges', 'mercadopago_pix_payments');
    }
};
