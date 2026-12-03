@extends('layouts.app')
@section('title', 'Revise '.$req->reference)
@section('content')
<div class="page-head">
    <div><h1>Revise {{ $req->reference }}</h1><p>This becomes version {{ $req->current_version + 1 }}. Earlier versions stay on record.</p></div>
    <a class="btn secondary" href="{{ route('requests.show', $req) }}">Back to request</a>
</div>
@if($decision)
    <div class="notice-bar"><strong>{{ $decision->status->label() }} at "{{ $decision->name }}"</strong> by {{ $decision->actedBy?->name }}:
        <div class="quote" style="background:#fff">{{ $decision->comment }}</div></div>
@endif
<div class="card">
    <form method="post" action="{{ route('requests.update', $req) }}">
        @csrf @method('PUT')
        <div class="field">
            <label for="title">Title</label>
            <input id="title" type="text" name="title" value="{{ old('title', $version->title) }}" maxlength="160" required>
            @error('title')<div class="err">{{ $message }}</div>@enderror
        </div>
        <div class="form-grid">
            @foreach($type->fields as $field)@include('partials.field-input', ['field' => $field, 'values' => $version->data])@endforeach
        </div>
        <div class="field">
            <label for="note">What did you change?</label>
            <textarea id="note" name="note" maxlength="1000">{{ old('note') }}</textarea>
            <div class="hint">Shown to the reviewers next to the new version.</div>
            @error('note')<div class="err">{{ $message }}</div>@enderror
        </div>
        <p class="small muted">After you resubmit, {{ $req->status->value === 'rejected' ? 'the chain starts again from step 1.' : 'it goes back to the step that asked for changes. Earlier approvals stay.' }}</p>
        <button class="btn" type="submit">Submit version {{ $req->current_version + 1 }}</button>
    </form>
</div>
@endsection
