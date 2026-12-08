<?php

namespace BagistoMercadoPagoPix\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Webkul\Sales\Models\OrderProxy;

class Charge extends Model
{
    /**
     * Payment by Pix.
     */
    public const METHOD_PIX = 'pix';

    /**
     * Payment by credit or debit card.
     */
    public const METHOD_CARD = 'card';

    /**
     * Mercado Pago statuses after which it no longer changes the charge by itself.
     */
    public const FINAL_STATUSES = ['processed', 'canceled', 'failed', 'expired', 'refunded', 'charged_back'];

    /**
     * Statuses after which a card can be tried again on the same order.
     */
    public const RETRYABLE_STATUSES = ['awaiting_card', 'failed', 'canceled', 'expired', 'error'];

    /**
     * The table holding one charge per order.
     *
     * @var string
     */
    protected $table = 'mercadopago_charges';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'order_id',
        'channel_code',
        'method',
        'reference',
        'idempotency_key',
        'view_token',
        'mp_order_id',
        'mp_payment_id',
        'status',
        'status_detail',
        'payment_type',
        'installments',
        'card_last_four',
        'amount',
        'refunded_amount',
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
     * The order this charge pays for.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderProxy::modelClass());
    }

    /**
     * Whether this is a Pix charge.
     */
    public function isPix(): bool
    {
        return $this->method === self::METHOD_PIX;
    }

    /**
     * Whether this is a card charge.
     */
    public function isCard(): bool
    {
        return $this->method === self::METHOD_CARD;
    }

    /**
     * Whether the money has reached the store.
     */
    public function isPaid(): bool
    {
        return $this->paid_at !== null;
    }

    /**
     * Whether Mercado Pago holds a charge that may still be paid.
     */
    public function hasOpenRemoteCharge(): bool
    {
        return filled($this->mp_order_id)
            && ! $this->isPaid()
            && ! in_array($this->status, [...self::FINAL_STATUSES, 'error'], true);
    }

    /**
     * Whether the customer may submit a card now, which never happens while an earlier attempt can still be paid.
     */
    public function acceptsCardAttempt(): bool
    {
        return $this->isCard()
            && ! $this->isPaid()
            && in_array($this->status, self::RETRYABLE_STATUSES, true);
    }

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'sandbox' => 'boolean',
            'installments' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }
}
