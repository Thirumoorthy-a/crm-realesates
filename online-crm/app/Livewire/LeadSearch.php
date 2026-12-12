<?php

namespace App\Livewire;

use App\Models\Lead;
use Livewire\Component;

class LeadSearch extends Component
{
    public string $query = '';

    public function render()
    {
        abort_unless(auth()->user()?->is_active, 403);
        $this->validate(['query' => ['string', 'max:150']]);
        $results = mb_strlen(trim($this->query)) >= 2
            ? Lead::visibleTo(auth()->user())->where(function ($leads) {
                $search = '%'.trim($this->query).'%';
                $leads->where('name', 'like', $search)->orWhere('phone', 'like', $search)->orWhere('lead_number', 'like', $search);
            })->latest()->limit(8)->get(['id', 'name', 'phone', 'lead_number']) : collect();

        return view('livewire.lead-search', ['results' => $results]);
    }
}
