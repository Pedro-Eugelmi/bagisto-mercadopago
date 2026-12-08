<?php

namespace BagistoMercadoPagoPix\Repositories;

use BagistoMercadoPagoPix\Models\Charge;
use Illuminate\Support\Collection;
use Webkul\Core\Eloquent\Repository;
use Webkul\Sales\Models\Order;

class ChargeRepository extends Repository
{
    /**
     * Specify the model class name.
     */
    public function model(): string
    {
        return Charge::class;
    }

    /**
     * Find the charge shown at a customer's payment page.
     */
    public function findByViewToken(string $token): ?Charge
    {
        return $this->model->newQuery()->where('view_token', $token)->first();
    }

    /**
     * Find the charge of an order.
     */
    public function findForOrder(int $orderId): ?Charge
    {
        return $this->model->newQuery()->where('order_id', $orderId)->first();
    }

    /**
     * Find the charge of a Mercado Pago order, whatever the case of its id.
     */
    public function findByMercadoPagoOrderId(string $id): ?Charge
    {
        return $this->model->newQuery()
            ->whereIn('mp_order_id', array_unique([$id, strtoupper($id)]))
            ->first();
    }

    /**
     * Lock a charge for the rest of the transaction, so two notices never settle it twice.
     */
    public function lockForUpdate(int $id): Charge
    {
        return $this->model->newQuery()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Charges Mercado Pago may still change, oldest check first.
     */
    public function openCharges(int $days = 31): Collection
    {
        return $this->model->newQuery()
            ->whereNotNull('mp_order_id')
            ->whereNull('paid_at')
            ->whereNotIn('status', [...Charge::FINAL_STATUSES, 'error'])
            ->where('created_at', '>=', now()->subDays($days))
            ->orderBy('last_checked_at')
            ->get();
    }

    /**
     * Card orders still waiting for a card that nobody has tried for the given minutes.
     */
    public function abandonedCardCharges(int $minutes): Collection
    {
        return $this->model->newQuery()
            ->where('method', Charge::METHOD_CARD)
            ->whereNull('paid_at')
            ->whereIn('status', Charge::RETRYABLE_STATUSES)
            ->where('updated_at', '<', now()->subMinutes($minutes))
            ->whereHas('order', fn ($query) => $query->where('status', Order::STATUS_PENDING_PAYMENT))
            ->get();
    }
}
