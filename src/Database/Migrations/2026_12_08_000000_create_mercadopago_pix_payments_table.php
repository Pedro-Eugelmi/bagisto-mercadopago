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
        Schema::create('mercadopago_pix_payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('order_id');
            $table->string('channel_code');
            $table->string('reference')->unique();
            $table->string('idempotency_key')->unique();
            $table->string('view_token', 64)->unique();
            $table->string('mp_order_id')->nullable()->unique();
            $table->string('mp_payment_id')->nullable();
            $table->string('status')->default('creating');
            $table->string('status_detail')->nullable();
            $table->decimal('amount', 12, 4);
            $table->string('currency', 3);
            $table->boolean('sandbox')->default(false);
            $table->text('qr_code')->nullable();
            $table->longText('qr_code_base64')->nullable();
            $table->text('ticket_url')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamps();

            $table->foreign('order_id')->references('id')->on('orders')->onDelete('cascade');
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('mercadopago_pix_payments');
    }
};
