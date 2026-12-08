<?php

namespace BagistoMercadoPagoPix\Console;

use BagistoMercadoPagoPix\Repositories\PixPaymentRepository;
use BagistoMercadoPagoPix\Services\PaymentSettler;
use Illuminate\Console\Command;
use Throwable;

class SyncPixPayments extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mercadopago-pix:sync';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Ask Mercado Pago about every open Pix charge, in case a notice was lost';

    /**
     * Execute the console command.
     */
    public function handle(PixPaymentRepository $pixPaymentRepository, PaymentSettler $settler): int
    {
        $charges = $pixPaymentRepository->openCharges();

        foreach ($charges as $payment) {
            try {
                $this->line('Order '.$payment->order_id.': '.$settler->sync($payment));
            } catch (Throwable $e) {
                report($e);

                $this->error('Order '.$payment->order_id.': '.class_basename($e));
            }
        }

        $this->info($charges->count().' open charge(s) checked.');

        return self::SUCCESS;
    }
}
