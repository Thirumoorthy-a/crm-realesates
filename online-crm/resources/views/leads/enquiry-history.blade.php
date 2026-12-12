<section aria-label="Enquiry history entries">
@forelse($enquiries as $enquiry)
@php
    $details = json_decode($enquiry->metadata ?? '{}', true) ?: [];
    $snapshot = $details['enquiry_details'] ?? [];
@endphp
<article style="border:1px solid #ddd6fe;border-left:4px solid #7c3aed;border-radius:12px;padding:16px;margin:14px 0;overflow-wrap:anywhere">
<div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><strong>Enquiry #{{ $enquiry->id }}</strong><span class="status-badge">{{ $enquiry->source }}</span></div>
<dl style="display:grid;grid-template-columns:minmax(90px,120px) minmax(0,1fr);gap:8px 12px;margin:16px 0">
<dt>Received</dt><dd style="margin:0">{{ \Illuminate\Support\Carbon::parse($enquiry->created_at)->format('d M Y, h:i A') }} ({{ config('app.timezone') }})</dd>
@if(!empty($details['meta_submitted_at']))
<dt>Submitted</dt><dd style="margin:0">{{ $details['meta_submitted_at'] }}</dd>
@endif
<dt>Page name</dt><dd style="margin:0"><strong>{{ $details['meta_page_name'] ?? 'Not recorded' }}</strong>
@if(!empty($details['meta_page_id']))
<br><small class="muted">Page ID: {{ $details['meta_page_id'] }}</small>
@endif
</dd>
<dt>Instant Form</dt><dd style="margin:0"><strong>{{ $details['meta_form_name'] ?? 'Not recorded' }}</strong>
@if(!empty($details['meta_form_id']))
<br><small class="muted">Form ID: {{ $details['meta_form_id'] }}</small>
@endif
</dd>
<dt>Campaign</dt><dd style="margin:0">{{ $enquiry->campaign ?: 'Not recorded' }}</dd>
<dt>External lead ID</dt><dd style="margin:0">{{ $enquiry->external_id ?: 'Not recorded' }}</dd>
@if(!empty($details['meta_ad_id']))
<dt>Ad ID</dt><dd style="margin:0">{{ $details['meta_ad_id'] }}</dd>
@endif
</dl>
@if(!empty($snapshot))
<details><summary style="cursor:pointer;color:#6d28d9">Contact details and answers for this submission</summary>
<p><strong>{{ $snapshot['name'] ?? '' }}</strong><br>{{ $snapshot['phone'] ?? '' }}<br>{{ $snapshot['email'] ?? '' }}</p>
<p style="white-space:pre-line">{{ $snapshot['inquiry'] ?? '' }}</p></details>
@endif
</article>
@empty
<p class="muted">No enquiry history recorded.</p>
@endforelse
</section>
