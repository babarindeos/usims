<?php

use App\Modules\Admissions\Services\OfferService;
use App\Modules\Finance\Gateways\GatewayRegistry;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Lms\Services\LmsReconciler;
use App\Modules\Lms\Services\LmsSyncProcessor;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Offers not answered by their acceptance deadline lapse each night.
Schedule::call(fn () => app(OfferService::class)->expireOverdue())->dailyAt('00:30')->name('admissions:expire-offers');

// Late payment charges are added once to open invoices past their schedule's late date.
Schedule::call(fn () => app(InvoiceService::class)->applyLateCharges())->dailyAt('01:00')->name('finance:late-charges');

// Online payments whose webhook never arrived are requeried with the gateway (up to three days old).
Schedule::call(function () {
    PaymentTransaction::where('status', 'pending')->whereIn('gateway', array_keys(GatewayRegistry::ONLINE))
        ->whereBetween('created_at', [now()->subDays(3), now()->subMinutes(15)])->limit(200)
        ->each(fn ($tx) => app(PaymentService::class)->verify($tx, 'requery'));
})->everyThirtyMinutes()->name('finance:requery-pending')->withoutOverlapping();

// Moodle outbox: retries due rows (queued jobs handle new rows at once); nothing runs until Moodle is configured.
Artisan::command('lms:sync', fn () => $this->info(app(LmsSyncProcessor::class)->sweep().' Moodle sync rows attempted.'))->purpose('Process due Moodle sync rows');
Schedule::command('lms:sync')->everyMinute()->withoutOverlapping();

// Safety net: queue anything official that Moodle was never told about.
Artisan::command('lms:reconcile', fn () => $this->info(json_encode(app(LmsReconciler::class)->run())))->purpose('Queue missing Moodle courses and enrolments');
Schedule::command('lms:reconcile')->hourly()->withoutOverlapping();
