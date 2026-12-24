<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\GenerateOrdersReportJob;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $paymentStatus = (string) $request->query('odeme', '');

        $query = Order::query()
            ->with(['user', 'coupon', 'subOrders.seller'])
            ->latest('id');

        if (in_array($paymentStatus, ['paid', 'pending', 'failed'], true)) {
            $query->where('payment_status', $paymentStatus);
        }

        $reportFiles = collect(Storage::disk('local')->files('reports'))
            ->filter(static fn (string $path): bool => str_ends_with($path, '.csv'))
            ->map(static fn (string $path): string => basename($path))
            ->sortDesc()
            ->take(5)
            ->values();

        return view('admin.orders.index', [
            'orders' => $query->paginate(20)->withQueryString(),
            'paymentStatus' => $paymentStatus,
            'paidTotal' => round((float) Order::query()->where('payment_status', 'paid')->sum('total'), 2),
            'reportFiles' => $reportFiles,
        ]);
    }

    public function queueReport(Request $request): RedirectResponse
    {
        $paymentStatus = (string) $request->input('odeme', '');

        GenerateOrdersReportJob::dispatch(
            requestedByUserId: (int) $request->user()->id,
            paymentStatus: $paymentStatus,
        );

        return redirect()
            ->route('admin.orders.index', $paymentStatus !== '' ? ['odeme' => $paymentStatus] : [])
            ->with('status', 'Sipariş raporu üretim işi kuyruğa alındı. Hazır olduğunda aşağıdan indirebilirsiniz.');
    }

    public function downloadReport(string $filename): StreamedResponse
    {
        abort_unless((bool) preg_match('/^[A-Za-z0-9._-]+\.csv$/', $filename), 404);

        $path = 'reports/'.$filename;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $paymentStatus = (string) $request->query('odeme', '');

        $query = Order::query()
            ->with(['user', 'subOrders.seller'])
            ->latest('id');

        if (in_array($paymentStatus, ['paid', 'pending', 'failed'], true)) {
            $query->where('payment_status', $paymentStatus);
        }

        $filename = 'laramart-siparisler-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // Excel UTF-8 BOM (Türkçe karakterlerin bozulmaması için)
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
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

            $query->chunk(200, function ($orders) use ($out): void {
                foreach ($orders as $order) {
                    $sellers = $order->subOrders
                        ->map(fn ($sub): string => $sub->seller->store_name)
                        ->filter()
                        ->unique()
                        ->implode(', ');

                    $commission = round((float) $order->subOrders->sum('commission_amount'), 2);

                    fputcsv($out, [
                        $order->order_number,
                        $order->created_at->format('d.m.Y H:i'),
                        $order->user->name,
                        $order->user->email,
                        $order->payment_status,
                        $sellers,
                        $order->subOrders->count(),
                        number_format((float) $order->subtotal, 2, ',', ''),
                        number_format((float) $order->discount, 2, ',', ''),
                        number_format((float) $order->shipping, 2, ',', ''),
                        number_format((float) $order->total, 2, ',', ''),
                        number_format($commission, 2, ',', ''),
                    ], ';');
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
