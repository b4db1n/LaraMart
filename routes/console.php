<?php

use App\Models\Cart;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Üretim ortamı zamanlanmış görevleri (cron: php artisan schedule:run)
Schedule::command('sanctum:prune-expired --hours=24')
    ->dailyAt('02:30')
    ->withoutOverlapping();

Schedule::command('queue:prune-failed --hours=72')
    ->dailyAt('03:00')
    ->withoutOverlapping();

Schedule::call(static function (): void {
    Cart::query()
        ->whereNull('user_id')
        ->where('updated_at', '<', now()->subDays(7))
        ->delete();
})
    ->name('prune-abandoned-guest-carts')
    ->dailyAt('03:30')
    ->withoutOverlapping();
