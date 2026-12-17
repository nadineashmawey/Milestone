@extends('layouts.app')

@section('title', 'Admin Imports')

@push('styles')
    @vite('resources/css/academic-admin.css')
@endpush

@section('page')
<main id="main" class="workspace-page"><div class="workspace-container workspace-import-container">
    @if($result)
        <section class="workspace-success"><span class="workspace-success-mark">✓</span><p class="projects-eyebrow">Import complete</p><h1>Import results</h1>
            <dl class="workspace-import-result-counts"><div><dt>Created</dt><dd>{{ $result['created'] }}</dd></div><div><dt>Updated</dt><dd>{{ $result['updated'] }}</dd></div><div><dt>Skipped</dt><dd>{{ $result['skipped'] }}</dd></div><div><dt>Failed rows</dt><dd>{{ $result['failed'] }}</dd></div></dl>
            <p>Existing accounts kept their roles and passwords.</p>
            <div class="workspace-actions workspace-result-actions">
                @if($result['failed'] > 0)<a class="ms-button" href="{{ route('admin.imports.failed-rows') }}">Download rows to fix</a><a class="ms-button ms-button--primary" href="{{ route('admin.imports', ['correct' => 1]) }}">Upload corrected file</a>
                @else<a class="ms-button ms-button--primary" href="{{ route('admin.imports', ['correct' => 1]) }}">Upload another CSV</a>@endif
            </div>
        </section>
    @else
        <header class="workspace-heading"><div><p class="projects-eyebrow">Admin · Bulk import</p><h1>Import university users</h1><p>Upload, validate, review duplicates, then confirm the roster.</p></div></header>
        @if($errors->any())<p class="workspace-error" role="alert">{{ $errors->first() }}</p>@endif
        <div class="workspace-import-layout"><aside class="workspace-steps"><div class="is-active"><b>1</b><span><strong>Upload CSV</strong><small>Students, professors, or TAs</small></span></div><div class="{{ $preview ? 'is-active' : '' }}"><b>2</b><span><strong>Validate and preview</strong><small>Check required columns and rows</small></span></div><div><b>3</b><span><strong>Confirm import</strong><small>Review existing account changes</small></span></div></aside>
            <section class="workspace-card workspace-import-card">
                @if(!$preview)
                    <form method="post" action="{{ route('admin.imports.preview') }}" enctype="multipart/form-data">@csrf
                        <div class="workspace-section-head"><div><h2>Upload CSV</h2><p>Required columns: first_name, last_name, email, university_id.</p></div></div>
                        <div class="workspace-fields"><label>Account type<select name="account_type" required><option @selected(old('account_type', $accountType) === 'Students')>Students</option><option @selected(old('account_type', $accountType) === 'Professors')>Professors</option><option @selected(old('account_type', $accountType) === 'Teaching Assistants')>Teaching Assistants</option></select></label><label>Semester roster<select name="course" required><option>Fall 2026 · CS 490</option><option>Fall 2026 · CS 342</option></select></label></div>
                        <label class="workspace-file" data-csv-dropzone>
                            <strong data-csv-prompt>Drop a CSV here or choose a file</strong><span id="csv-file-guidance">Maximum 5 MB · CSV format</span>
                            <input type="file" id="roster" name="roster" accept=".csv,text/csv" aria-describedby="csv-file-guidance csv-file-feedback" required>
                            <small id="csv-file-feedback" class="workspace-file-feedback" aria-live="polite"></small>
                        </label>
                        <div class="workspace-note"><strong>Account setup</strong><p>New users get the selected role and a generated password. Existing users keep their current role and password. Course enrollment is handled separately.</p></div>
                        <div class="workspace-actions"><button class="ms-button ms-button--primary" type="submit">Validate CSV</button></div>
                    </form>
                @else
                    @php($counts = $preview['counts'])
                    @php($canCreate = $counts['valid'] > 0)
                    @php($canUpdate = $counts['updatable'] > 0)
                    <div class="workspace-section-head"><div><h2>Validation preview</h2><p>{{ $preview['total'] }} rows checked. Counts below include every row.</p></div></div>
                    <div class="workspace-summary">
                        <span class="workspace-badge workspace-badge--success">{{ $counts['valid'] }} Valid</span>
                        <span class="workspace-badge workspace-badge--warning">{{ $counts['already_exists'] }} Already exists</span>
                        <span class="workspace-badge workspace-badge--warning">{{ $counts['repeated_in_file'] }} Repeated in file</span>
                        <span class="workspace-badge workspace-badge--danger">{{ $counts['invalid'] }} Invalid</span>
                    </div>
                    <div class="workspace-import-table"><div class="workspace-import-row workspace-import-row--head"><span>Row</span><span>Name</span><span>Email</span><span>University ID</span><span>Status</span></div>
                        @foreach($preview['rows'] as $row)
                            <div class="workspace-import-record">
                                <div class="workspace-import-row">
                                    <span aria-label="Row {{ $row['row'] }}">{{ $row['row'] }}</span>
                                    <strong data-label="Name">{{ $row['name'] }}</strong>
                                    <span data-label="Email">{{ $row['email'] }}</span>
                                    <span data-label="University ID">{{ $row['university_id'] }}</span>
                                    <div class="workspace-import-status" data-label="Status">
                                        <span class="workspace-badge workspace-badge--{{ $row['result'] === 'Valid' ? 'success' : (in_array($row['result'], ['Already exists', 'Repeated in file'], true) ? 'warning' : 'danger') }}">{{ $row['result'] }}</span>
                                        @if($row['result'] === 'Already exists')
                                            @if($row['changes'] === [])<small class="workspace-import-reason">Matches university ID · No changes</small>
                                            @else
                                                <small class="workspace-import-reason">Existing account found by university ID.</small>
                                                <button class="workspace-import-change-toggle" type="button" aria-expanded="false" aria-controls="import-changes-{{ $row['row'] }}" data-import-change-toggle>{{ count($row['changes']) }} {{ \Illuminate\Support\Str::plural('change', count($row['changes'])) }}</button>
                                            @endif
                                        @elseif($row['result'] !== 'Valid')
                                            <small class="workspace-import-reason">{{ $row['reason'] }}</small>
                                        @endif
                                    </div>
                                </div>
                                @if($row['result'] === 'Already exists' && $row['changes'] !== [])
                                    <div class="workspace-import-change-row" id="import-changes-{{ $row['row'] }}" hidden>
                                        @foreach($row['changes'] as $change)
                                            <div class="workspace-import-change-item"><strong>{{ $change['label'] }}</strong><span><small>Old</small><del>{{ $change['old'] ?: '—' }}</del></span><span><small>New</small><ins>{{ $change['new'] ?: '—' }}</ins></span></div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if($counts['invalid'] > 0)<div class="workspace-import-actions-top"><a class="ms-button" href="{{ route('admin.imports.failed-rows') }}">Download rows to fix</a><span>Only invalid rows, with the original CSV columns, status, and reason.</span></div>@endif
                    <form method="post" action="{{ route('admin.imports.confirm') }}" data-import-confirm data-valid-rows="{{ $counts['valid'] }}" data-updatable="{{ $counts['updatable'] }}">@csrf<label class="workspace-field" for="duplicate-mode">Duplicate handling<select id="duplicate-mode" name="duplicate_mode"><option value="Skip existing">Skip existing</option>@if($canUpdate)<option value="Update existing">Update existing</option>@endif</select></label>
                        <p class="workspace-no-import" role="status" data-no-importable @if($canCreate) hidden @endif>
                            Nothing to import: {{ $counts['already_exists'] }} {{ \Illuminate\Support\Str::plural('account', $counts['already_exists']) }} {{ $counts['already_exists'] === 1 ? 'already exists' : 'already exist' }}, {{ $counts['repeated_in_file'] }} {{ \Illuminate\Support\Str::plural('row', $counts['repeated_in_file']) }} {{ $counts['repeated_in_file'] === 1 ? 'is' : 'are' }} repeated and {{ $counts['invalid'] }} {{ \Illuminate\Support\Str::plural('row', $counts['invalid']) }} {{ $counts['invalid'] === 1 ? 'is' : 'are' }} invalid.
                            @if($canUpdate)<span data-update-guidance @if($canCreate) hidden @endif>Choose Update existing to apply them.</span>@endif
                        </p>
                        @if($canUpdate)<p class="workspace-import-update-note">Update existing changes only the reviewed name, email, and university ID fields. Roles and passwords are never changed.</p>@endif
                        <div class="workspace-actions"><a class="ms-button" href="{{ route('admin.imports', ['correct' => 1]) }}">Upload corrected file</a><button class="ms-button ms-button--primary" type="submit" data-confirm-import @disabled(! $canCreate)>Confirm import</button></div></form>
                @endif
            </section>
        </div>
    @endif
</div></main>
@endsection

@push('scripts')
<script>
(() => {
    document.querySelectorAll('[data-import-change-toggle]').forEach(button => {
        button.addEventListener('click', () => {
            const details = document.getElementById(button.getAttribute('aria-controls'));
            if (!details) return;
            const expanded = button.getAttribute('aria-expanded') === 'true';
            button.setAttribute('aria-expanded', String(!expanded));
            details.hidden = expanded;
        });
    });
})();
</script>
<script>
(() => {
    const dropzone = document.querySelector('[data-csv-dropzone]');
    const input = document.getElementById('roster');
    const prompt = document.querySelector('[data-csv-prompt]');
    const feedback = document.getElementById('csv-file-feedback');
    if (!dropzone || !input || !prompt || !feedback) return;
    let dragDepth = 0;
    function selectFile(file) {
        if (!file) return;
        if (!file.name.toLowerCase().endsWith('.csv')) { input.value = ''; prompt.textContent = 'Drop a CSV here or choose a file'; feedback.textContent = 'Please choose a .csv file.'; feedback.dataset.state = 'error'; return; }
        if (file.size > 5 * 1024 * 1024) { input.value = ''; prompt.textContent = 'Drop a CSV here or choose a file'; feedback.textContent = 'This file is larger than 5 MB. Choose a smaller CSV.'; feedback.dataset.state = 'error'; return; }
        const transfer = new DataTransfer(); transfer.items.add(file); input.files = transfer.files;
        prompt.textContent = file.name; feedback.textContent = `${Math.max(1, Math.round(file.size / 1024))} KB · Ready to validate`; feedback.dataset.state = 'ready';
    }
    input.addEventListener('change', () => selectFile(input.files[0]));
    dropzone.addEventListener('dragenter', event => { event.preventDefault(); event.stopPropagation(); dragDepth++; dropzone.classList.add('is-dragging'); });
    dropzone.addEventListener('dragover', event => { event.preventDefault(); event.stopPropagation(); dropzone.classList.add('is-dragging'); });
    dropzone.addEventListener('dragleave', event => { event.preventDefault(); event.stopPropagation(); dragDepth = Math.max(0, dragDepth - 1); if (!dragDepth) dropzone.classList.remove('is-dragging'); });
    dropzone.addEventListener('drop', event => { event.preventDefault(); event.stopPropagation(); dragDepth = 0; dropzone.classList.remove('is-dragging'); const files = event.dataTransfer?.files; if (!files || files.length !== 1) { input.value = ''; prompt.textContent = 'Drop a CSV here or choose a file'; feedback.textContent = 'Drop one CSV file at a time.'; feedback.dataset.state = 'error'; return; } selectFile(files[0]); });
})();
</script>
<script>
(() => {
    const form = document.querySelector('[data-import-confirm]'); if (!form) return;
    const mode = document.getElementById('duplicate-mode'); const submit = form.querySelector('[data-confirm-import]'); const note = form.querySelector('[data-no-importable]');
    const valid = Number(form.dataset.validRows || 0); const updatable = Number(form.dataset.updatable || 0);
    function update() {
        const updatesSelected = mode.value === 'Update existing' && updatable > 0;
        const possible = valid > 0 || updatesSelected;
        submit.disabled = !possible;
        if (note) {
            note.hidden = valid > 0 || updatesSelected;
            const guidance = note.querySelector('[data-update-guidance]');
            if (guidance) guidance.hidden = mode.value === 'Update existing';
        }
    }
    mode.addEventListener('change', update); update();
})();
</script>
@endpush
