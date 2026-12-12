<?php

namespace App\Jobs;

use App\Models\IntegrationEvent;
use App\Services\WhatsappIngestionService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessWhatsappEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $eventId)
    {
        $this->afterCommit();
    }

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(WhatsappIngestionService $service): void
    {
        $service->process($this->eventId, $this->attempts());
    }

    public function failed(?Throwable $exception): void
    {
        $error = match ($exception instanceof \RuntimeException ? $exception->getMessage() : '') {
            'WhatsApp account disabled.' => 'WhatsApp capture is paused. Enable this connection before retrying.',
            'Invalid message sender.' => 'WhatsApp sender phone number is invalid. Check the server log before retrying.',
            'WhatsApp routing executive is unavailable.' => 'Assigned employee is unavailable. Check this ad rule and the default employee: active account, available status, active team and sales role are required.',
            'WhatsApp routing capacity reached.' => 'Assigned employee has reached their open-lead capacity. Increase capacity or assign this ad to another available employee, then retry.',
            default => 'WhatsApp processing failed. Check the latest server log for this event; routing, database or notification delivery may have failed.',
        };
        IntegrationEvent::whereKey($this->eventId)->update(['status' => 'FAILED', 'attempts' => $this->tries, 'error' => $error]);
    }
}
