<?php

namespace App\Notifications;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CrmNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $message, public string $url)
    {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return (Company::find(1)?->notification_settings['email'] ?? false) ? ['database', 'mail'] : ['database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('CRM notification')->line($this->message)->action('Open CRM', url($this->url));
    }

    public function toArray(object $notifiable): array
    {
        return ['message' => $this->message, 'url' => $this->url];
    }
}
