<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class RecordAccess
{
    public function resolve(string $type, int $id, User $user, bool $write = false): Model
    {
        $record = match ($type) {
            'lead' => Lead::visibleTo($user)->findOrFail($id),
            'project' => Project::visibleTo($user)->findOrFail($id),
            'plot' => Plot::whereIn('project_id', Project::visibleTo($user)->select('id'))->findOrFail($id),
            'booking' => Booking::whereIn('lead_id', Lead::visibleTo($user)->select('id'))->findOrFail($id),
            default => abort(404),
        };
        if ($write) {
            abort_unless($type === 'lead' ? $user->can('update', $record) : $user->can('manage-company'), 403);
        }

        return $record;
    }
}
