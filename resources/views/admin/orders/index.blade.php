<x-layouts.storefront title="Siparişler & CSV Dışa Aktarma — Admin Paneli">
    <section class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-extrabold text-slate-900">Tüm Platform Siparişleri</h1>
                <p class="text-sm text-slate-600">
                    Ödenmiş Sipariş Toplamı: <strong class="text-indigo-700">{{ number_format($paidTotal, 2, ',', '.') }} TL</strong>
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="POST" action="{{ route('admin.orders.reports.queue') }}">
                    @csrf
                    <input type="hidden" name="odeme" value="{{ $paymentStatus }}">
                    <button
                        type="submit"
                        data-test="queue-orders-report"
                        class="rounded-lg bg-indigo-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-indigo-700 transition"
                    >
                        Kuyrukta Rapor Üret
                    </button>
                </form>
                <a
                    href="{{ route('admin.orders.export', $paymentStatus !== '' ? ['odeme' => $paymentStatus] : []) }}"
                    data-test="export-orders-csv"
                    class="rounded-lg bg-emerald-600 px-4 py-2.5 text-xs font-bold text-white hover:bg-emerald-700 transition"
                >
                    Excel / CSV Olarak İndir ↓
                </a>
            </div>
        </div>

        <x-admin.nav />

        @if (isset($reportFiles) && $reportFiles->isNotEmpty())
            <div class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-4 space-y-2">
                <p class="text-xs font-bold uppercase tracking-wider text-indigo-800">Kuyrukta Üretilmiş Hazır Raporlar</p>
                <div class="flex flex-wrap gap-2">
                    @foreach ($reportFiles as $file)
                        <a
                            href="{{ route('admin.orders.reports.download', $file) }}"
                            class="inline-flex items-center gap-1.5 rounded-lg border border-indigo-200 bg-white px-3 py-1.5 text-xs font-semibold text-indigo-700 hover:bg-indigo-100"
                        >
                            <span>{{ $file }}</span>
                            <span>↓</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            @foreach (['' => 'Tümü', 'paid' => 'Ödendi', 'pending' => 'Bekliyor', 'failed' => 'Başarısız'] as $key => $label)
                <a
                    href="{{ route('admin.orders.index', $key !== '' ? ['odeme' => $key] : []) }}"
                    class="rounded-full px-3.5 py-1.5 text-xs font-bold transition {{ $paymentStatus === $key ? 'bg-indigo-600 text-white' : 'border border-slate-200 bg-white text-slate-700 hover:border-indigo-300' }}"
                >
                    {{ $label }}
                </a>
            @endforeach
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-bold uppercase text-slate-500">
                    <tr>
                        <th class="px-4 py-3.5">Sipariş No</th>
                        <th class="px-4 py-3.5">Müşteri</th>
                        <th class="px-4 py-3.5">Alt Siparişler</th>
                        <th class="px-4 py-3.5">Ödeme</th>
                        <th class="px-4 py-3.5 text-right">Komisyon</th>
                        <th class="px-4 py-3.5 text-right">Toplam</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($orders as $order)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3.5">
                                <p class="font-mono font-bold text-slate-900">{{ $order->order_number }}</p>
                                <p class="text-xs text-slate-500">{{ $order->created_at->format('d.m.Y H:i') }}</p>
                            </td>
                            <td class="px-4 py-3.5">
                                <p class="font-semibold text-slate-800">{{ $order->user?->name ?? 'Misafir' }}</p>
                                <p class="text-xs text-slate-500">{{ $order->user?->email ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3.5 text-xs space-y-1">
                                @foreach ($order->subOrders as $sub)
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-semibold text-slate-700">{{ $sub->seller?->store_name }}</span>
                                        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $sub->status->badgeClass() }}">
                                            {{ $sub->status->label() }}
                                        </span>
                                    </div>
                                @endforeach
                            </td>
                            <td class="px-4 py-3.5">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $order->payment_status === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $order->payment_status === 'paid' ? 'Ödendi' : ucfirst($order->payment_status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-right font-semibold text-emerald-700">
                                {{ number_format((float) $order->subOrders->sum('commission_amount'), 2, ',', '.') }} TL
                            </td>
                            <td class="px-4 py-3.5 text-right font-extrabold text-slate-900">
                                {{ number_format((float) $order->total, 2, ',', '.') }} TL
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-slate-500">Sipariş bulunmuyor.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div>
            {{ $orders->links() }}
        </div>
    </section>
</x-layouts.storefront>
