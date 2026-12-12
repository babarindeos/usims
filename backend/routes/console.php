<?php

use App\Modules\Admissions\Services\OfferService;
use App\Modules\Core\Services\DatabaseBackup;
use App\Modules\Core\Services\SystemHealth;
use App\Modules\Finance\Gateways\GatewayRegistry;
use App\Modules\Finance\Models\PaymentTransaction;
use App\Modules\Finance\Services\InvoiceService;
use App\Modules\Finance\Services\PaymentService;
use App\Modules\Lms\Services\LmsReconciler;
use App\Modules\Lms\Services\LmsSyncProcessor;
use App\Modules\Workflow\Services\WorkflowReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

// Approvals past their stage's due time: remind whoever can decide, then daily while overdue.
Artisan::command('workflow:remind', fn () => $this->info(json_encode(app(WorkflowReminders::class)->sendOverdue())))->purpose('Remind approvers of overdue approvals');
Schedule::command('workflow:remind')->hourlyAt(15)->withoutOverlapping();

// Lets the health check confirm the scheduler is running.
Schedule::call(fn () => Cache::put(SystemHealth::HEARTBEAT_KEY, now(), now()->addHour()))->everyMinute()->name('usims:heartbeat');

// Nightly PostgreSQL backup, verified with pg_restore --list, older dumps pruned. Copy them off the server.
Artisan::command('usims:backup', function () {
    $r = app(DatabaseBackup::class)->run();
    $this->info(sprintf('Backup %s (%s MB, %d tables). Removed %d old backup(s).', $r['file'], number_format($r['size'] / 1048576, 1), $r['tables'], $r['pruned']));
})->purpose('Back up the database');
Schedule::command('usims:backup')->dailyAt('02:00')->withoutOverlapping()->onOneServer();

Artisan::command('usims:health', function () {
    $r = app(SystemHealth::class)->report();
    foreach ($r['checks'] as $c) {
        $this->line(str_pad(strtoupper($c['status']), 5).' '.str_pad($c['name'], 13).' '.$c['detail']);
    }

    return $r['status'] === 'fail' ? 1 : 0;
})->purpose('Show operational health checks');
