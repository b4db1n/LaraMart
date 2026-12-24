<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrdersReportReadyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $filename,
        public readonly int $rowCount,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('LaraMart Sipariş Raporunuz Hazır')
            ->greeting('Merhaba,')
            ->line("Talep ettiğiniz sipariş raporu kuyrukta üretildi ({$this->rowCount} kayıt).")
            ->action('Raporu İndir', route('admin.orders.reports.download', $this->filename))
            ->line('Bu rapor yalnızca yetkili yöneticiler tarafından indirilebilir.');
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Sipariş Raporu Hazır',
            'message' => "{$this->filename} dosyası {$this->rowCount} sipariş kaydı ile hazırlandı.",
            'url' => route('admin.orders.reports.download', $this->filename),
            'filename' => $this->filename,
            'row_count' => $this->rowCount,
        ];
    }
}
