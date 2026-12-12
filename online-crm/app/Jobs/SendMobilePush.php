<?php

namespace App\Jobs;

use App\Models\MobileAccessToken;
use App\Models\User;
use App\Services\MobilePushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Schema;

class SendMobilePush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $userId, public array $data, public ?string $message = null)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(MobilePushService $push): void
    {
        if (! Schema::hasTable('mobile_access_tokens')) {
            return;
        }
        $user = User::find($this->userId);
        if (! $user?->is_active) {
            return;
        }
        foreach (MobileAccessToken::where('user_id', $user->id)->where('expires_at', '>', now())->where('notifications_enabled', true)->whereNotNull('push_token')->get() as $device) {
            if (hash_equals($device->password_stamp, hash('sha256', $user->password))) {
                $push->send($device, array_replace($this->data, ['recipient_id' => (string) $user->id]), $this->message);
            }
        }
    }
}
