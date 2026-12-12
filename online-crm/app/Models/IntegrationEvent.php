<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationEvent extends Model
{
    public const INBOX_LIMIT = 200;

    protected static function booted(): void
    {
        static::saved(fn () => static::trimInbox());
    }

    public static function inboxCutoff(): ?int
    {
        return static::orderByDesc('id')->skip(static::INBOX_LIMIT - 1)->value('id');
    }

    public static function trimInbox(): void
    {
        $cutoff = static::inboxCutoff();
        $cleared = IntegrationAccount::all()->filter(fn ($account) => !empty($account->settings['inbox_cleared_through_id']));
        foreach ($cleared as $account) {
            static::where('integration_account_id', $account->id)->where('id', '<=', (int) $account->settings['inbox_cleared_through_id'])
                ->whereIn('status', ['PROCESSED', 'TEST_PROCESSED', 'FAILED'])
                ->update(['payload' => \Illuminate\Support\Facades\Crypt::encryptString('[]'), 'error' => null, 'status' => 'PURGED']);
        }
        if ($cutoff === null) {
            return;
        }
        // Keep tiny deduplication receipts. Pending work keeps its payload until
        // processed; saving its terminal status triggers this cleanup again.
        static::where('id', '<', $cutoff)->whereIn('status', ['PROCESSED', 'TEST_PROCESSED', 'FAILED'])
            ->update(['payload' => \Illuminate\Support\Facades\Crypt::encryptString('[]'), 'error' => null, 'status' => 'PURGED']);
    }

    public function scopeInbox(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        $cutoff = static::inboxCutoff();

        $query->when($cutoff !== null, fn ($builder) => $builder->where('id', '>=', $cutoff));
        foreach (IntegrationAccount::all() as $account) {
            $through = (int) ($account->settings['inbox_cleared_through_id'] ?? 0);
            if ($through > 0) {
                $query->where(fn ($builder) => $builder->where('integration_account_id', '!=', $account->id)->orWhere('id', '>', $through));
            }
        }

        return $query;
    }

    protected $fillable = ['integration_account_id', 'external_id', 'payload', 'status', 'attempts', 'error', 'lead_id', 'processed_at'];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'processed_at' => 'datetime'];
    }
}
