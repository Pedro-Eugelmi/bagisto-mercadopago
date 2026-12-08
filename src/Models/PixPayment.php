<?php

namespace BagistoMercadoPagoPix\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Sales\Models\OrderProxy;

class PixPayment extends Model
{
    /**
     * Statuses after which Mercado Pago no longer changes the payment.
     */
    public const FINAL_STATUSES = ['processed', 'canceled', 'failed', 'expired', 'refunded', 'charged_back'];

    /**
     * The table holding one row per Pix charge.
     *
     * @var string
     */
    protected $table = 'mercadopago_pix_payments';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'order_id',
        'channel_code',
        'reference',
        'idempotency_key',
        'view_token',
        'mp_order_id',
        'mp_payment_id',
        'status',
        'status_detail',
        'amount',
        'currency',
        'sandbox',
        'qr_code',
        'qr_code_base64',
        'ticket_url',
        'expires_at',
        'paid_at',
        'last_checked_at',
    ];

    /**
     * The attributes that are hidden from arrays.
     *
     * @var array
     */
    protected $hidden = ['idempotency_key', 'view_token'];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'sandbox' => 'boolean',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * The order this charge pays for.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderProxy::modelClass());
    }

    /**
     * Whether the money has reached the store.
     */
    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * Whether Mercado Pago may still change the charge.
     */
    public function isOpen(): bool
    {
        return ! in_array($this->status, self::FINAL_STATUSES, true)
            && $this->status !== 'error';
    }
}
