<?php
namespace App\Providers;

use App\Payments\OmiseGateway;
use App\Payments\PaymentGateway;
use Illuminate\Support\ServiceProvider;

class PaymentServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, OmiseGateway::class);
    }
}
