<div class="global-search tw:relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
    <label class="sr-only" for="global-lead-search">Search leads by name, phone or lead number</label>
    <input id="global-lead-search" type="search" wire:model.live.debounce.300ms="query" @focus="open = true" @input="open = true" maxlength="150" placeholder="Search leads, phone, ID..." autocomplete="off" aria-controls="global-lead-results" :aria-expanded="open && $wire.query.length >= 2">
    @if(mb_strlen(trim($query)) >= 2)
    <div id="global-lead-results" class="global-search-results" x-show="open" x-cloak>
        <span wire:loading class="muted" role="status">Searching...</span>
        @forelse($results as $lead)<a href="{{ route('leads.show', $lead) }}"><strong>{{ $lead->name ?: $lead->phone }}</strong><small>{{ $lead->lead_number }} · {{ $lead->phone }}</small></a>@empty<p class="empty">No matching leads.</p>@endforelse
    </div>
    @endif
</div>
