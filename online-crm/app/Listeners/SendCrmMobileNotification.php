<?php

namespace App\Listeners;

use App\Jobs\SendMobilePush;
use App\Models\User;
use Illuminate\Notifications\Events\NotificationSent;

class SendCrmMobileNotification
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! ($event->notifiable instanceof User)) {
            return;
        }
        $data = $event->notification->toArray($event->notifiable);
        SendMobilePush::dispatch($event->notifiable->id, ['kind' => 'crm_update', 'notification_id' => $event->notification->id, 'url' => $data['url'] ?? '/notifications'], (string) ($data['message'] ?? 'New CRM update'));
    }
}
