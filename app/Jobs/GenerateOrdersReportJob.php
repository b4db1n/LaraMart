<?php

namespace App\Jobs;

use App\Models\Order;
use App\Models\User;
use App\Notifications\OrdersReportReadyNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

class GenerateOrdersReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $requestedByUserId,
        public readonly string $paymentStatus = '',
        public readonly ?string $filename = null,
    ) {}

    public function handle(): void
    {
        $query = Order::query()
            ->with(['user', 'subOrders.seller'])
            ->latest('id');

        if (in_array($this->paymentStatus, ['paid', 'pending', 'failed'], true)) {
            $query->where('payment_status', $this->paymentStatus);
        }

        $filename = $this->filename ?? 'laramart-siparis-raporu-'.now()->format('Ymd-His').'.csv';
        $relativePath = 'reports/'.$filename;

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return;
        }

        // Excel UTF-8 BOM
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'Sipariş No',
            'Tarih',
            'Müşteri Adı',
            'Müşteri E-posta',
            'Ödeme Durumu',
            'Satıcılar',
            'Alt Sipariş Sayısı',
            'Ara Toplam (TL)',
            'İndirim (TL)',
            'Kargo (TL)',
            'Genel Toplam (TL)',
            'Toplam Komisyon (TL)',
        ], ';');

        $rowCount = 0;

        $query->chunk(200, static function ($orders) use ($handle, &$rowCount): void {
            foreach ($orders as $order) {
                $sellers = $order->subOrders
                    ->map(static fn ($sub): string => (string) ($sub->seller->store_name ?? ''))
                    ->filter()
                    ->unique()
                    ->implode(', ');

                $commission = round((float) $order->subOrders->sum('commission_amount'), 2);

                fputcsv($handle, [
                    $order->order_number,
                    $order->created_at?->format('d.m.Y H:i') ?? '',
                    $order->user->name ?? 'Misafir',
                    $order->user->email ?? '-',
                    $order->payment_status,
                    $sellers,
                    $order->subOrders->count(),
                    number_format((float) $order->subtotal, 2, ',', ''),
                    number_format((float) $order->discount, 2, ',', ''),
                    number_format((float) $order->shipping, 2, ',', ''),
                    number_format((float) $order->total, 2, ',', ''),
                    number_format($commission, 2, ',', ''),
                ], ';');

                $rowCount++;
            }
        });

        rewind($handle);
        $csvContent = stream_get_contents($handle);
        fclose($handle);

        Storage::disk('local')->put($relativePath, $csvContent !== false ? $csvContent : '');

        $admin = User::query()->find($this->requestedByUserId);
        if ($admin !== null) {
            $admin->notify(new OrdersReportReadyNotification($filename, $rowCount));
        }
    }
}
