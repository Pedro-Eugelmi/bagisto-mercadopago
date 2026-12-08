<?php

namespace BagistoMercadoPagoPix\Console;

use BagistoMercadoPagoPix\Payment\MercadoPagoCard;
use BagistoMercadoPagoPix\Repositories\ChargeRepository;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use Illuminate\Console\Command;
use Throwable;
use Webkul\Sales\Repositories\OrderRepository;

class SyncCharges extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mercadopago:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ask Mercado Pago about every open charge, in case a notice was lost, and cancel card orders left without a card';

    /**
     * Execute the console command.
     */
    public function handle(ChargeRepository $chargeRepository, PaymentSettler $settler, OrderRepository $orderRepository): int
    {
        $charges = $chargeRepository->openCharges();

        foreach ($charges as $charge) {
            try {
                $this->line('Order '.$charge->order_id.': '.$settler->sync($charge));
            } catch (Throwable $e) {
                report($e);

                $this->error('Order '.$charge->order_id.': '.class_basename($e));
            }
        }

        $abandoned = $chargeRepository->abandonedCardCharges(MercadoPagoCard::ABANDON_AFTER_MINUTES);

        foreach ($abandoned as $charge) {
            try {
                $orderRepository->cancel($charge->order_id);

                $this->line('Order '.$charge->order_id.': canceled, no card was paid');
            } catch (Throwable $e) {
                report($e);
            }
        }

        $this->info($charges->count().' open charge(s) checked, '.$abandoned->count().' abandoned card order(s) canceled.');

        return self::SUCCESS;
    }
}
