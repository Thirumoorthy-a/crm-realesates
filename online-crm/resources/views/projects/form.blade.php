@csrf
<div class="lead-form">
@foreach (['name' => 'Project name', 'code' => 'Unique code', 'location' => 'Location', 'city' => 'City', 'district' => 'District', 'approval_reference' => 'DTCP / RERA reference'] as $field => $label)
<label>{{ $label }}<input name="{{ $field }}" value="{{ old($field, $project?->$field) }}" @required(in_array($field, ['name','code'])) maxlength="{{ $field === 'code' ? 30 : (in_array($field, ['city','district']) ? 100 : ($field === 'name' ? 150 : 200)) }}"></label>
@endforeach
<label>Project type<select name="type" required>@foreach(['Plots','Apartments','Villas','Commercial','Other'] as $type)<option @selected(old('type', $project?->type) === $type)>{{ $type }}</option>@endforeach</select></label>
<label>Branch<select name="branch_id"><option value="">No branch</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected((string) old('branch_id', $project?->branch_id) === (string) $branch->id)>{{ $branch->name }}</option>@endforeach</select></label>
<label>Price / sqft (INR)<input name="price_per_sqft" type="number" step="0.01" min="0" value="{{ old('price_per_sqft', $project?->price_per_sqft) }}"></label>
<label>Google Maps URL<input name="maps_url" type="url" value="{{ old('maps_url', $project?->maps_url) }}" maxlength="1000"></label>
<label>Status<select name="is_active"><option value="1" @selected(old('is_active', $project?->is_active ?? true))>Active</option><option value="0" @selected(!old('is_active', $project?->is_active ?? true))>Inactive</option></select></label>
<label>Assigned teams<select name="team_ids[]" multiple size="4">@foreach($teams as $team)<option value="{{ $team->id }}" @selected(in_array($team->id, old('team_ids', $project?->teams->pluck('id')->all() ?? [])))>{{ $team->name }}</option>@endforeach</select><small>Use Ctrl / Command to select multiple teams.</small></label>
@foreach(['address' => 'Address','description' => 'Description','amenities' => 'Amenities'] as $field => $label)<label class="wide">{{ $label }}<textarea name="{{ $field }}" rows="2">{{ old($field, $project?->$field) }}</textarea></label>@endforeach
<div class="wide"><button type="submit">Save project</button></div></div>
