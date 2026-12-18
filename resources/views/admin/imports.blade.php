@extends('layouts.admin')

@section('title', 'CSV Import')
@section('page-class', 'page imports-page')

@push('styles')
    <link rel="stylesheet" href="{{ route('admin.assets.css', ['path' => 'pages/admin-imports.css']) }}">
@endpush

@section('content')
<x-admin.page-header eyebrow="Admin · Bulk import" title="Import university users" description="Upload, validate and confirm only approved university account records." />

@if ($result)
    <section class="card import-complete" aria-live="polite">
        <span class="complete-mark">✓</span>
        <p class="eyebrow">Import complete</p>
        <h2>{{ $result['accepted'] }} {{ strtolower($result['account_type']) }} accepted</h2>
        <p>Only validated rows were added. Conflicting information was never overwritten.</p>
        <div class="result-grid">
            <div><strong>{{ $result['processed'] ?? (($result['accepted'] ?? 0) + ($result['skipped'] ?? 0) + ($result['rejected'] ?? 0) + ($result['conflicts'] ?? 0)) }}</strong><span>Processed</span></div>
            <div><strong>{{ $result['accepted'] }}</strong><span>Accepted</span></div>
            <div><strong>{{ $result['skipped'] }}</strong><span>Skipped duplicates</span></div>
            <div><strong>{{ $result['rejected'] }}</strong><span>Rejected</span></div>
            <div><strong>{{ $result['conflicts'] }}</strong><span>Need review</span></div>
        </div>
        <form method="post" action="{{ route('admin.imports.reset') }}">@csrf
            <button class="btn" type="submit">Import another CSV</button>
        </form>
    </section>
@else
    <div class="import-layout">
        <aside class="card import-steps" aria-label="Import progress">
            <div class="{{ $preview ? 'done' : 'active' }}"><b>{{ $preview ? '✓' : '1' }}</b><span><strong>Upload CSV</strong><small>Choose students or staff</small></span></div>
            <div class="{{ $preview ? 'active' : '' }}"><b>2</b><span><strong>Validate and preview</strong><small>Review every result</small></span></div>
            <div><b>3</b><span><strong>Confirm import</strong><small>Add accepted rows only</small></span></div>
        </aside>

        <section class="card import-workspace">
            @if ($errors->any())
                <div class="import-alert" role="alert"><strong>Import validation failed</strong><p>{{ $errors->first() }}</p></div>
            @endif

            @if (! $preview)
                <div class="section-heading"><div><h2>Upload CSV</h2><p>Maximum 5 MB · UTF-8 encoded CSV</p></div></div>
                <form method="post" action="{{ route('admin.imports.preview') }}" enctype="multipart/form-data" id="importForm">
                    @csrf
                    <div class="import-fields">
                        <label><span>Import type</span><select name="account_type" id="accountType" required><option value="Students">Students</option><option value="Staff">Staff (Professor or TA)</option></select></label>
                        <div class="template-actions"><span>Correct file format</span><a id="templateLink" href="{{ route('admin.imports.template', 'students') }}">Download student template</a></div>
                    </div>
                    <label class="dropzone" id="dropzone" for="roster">
                        <span class="upload-icon">↑</span><strong>Drop a CSV here or choose a file</strong>
                        <small id="fileLabel">Student: student_id, full_name, email, course_code, semester</small>
                        <input id="roster" name="roster" type="file" accept=".csv,text/csv" required>
                    </label>
                    <div class="import-note"><strong>Approved domains</strong><p>{{ implode(', ', $domains) }}. Identical duplicates are skipped; conflicts require review and never overwrite an account.</p></div>
                    <div class="form-actions end"><button class="btn" type="submit">Validate and preview</button></div>
                </form>
            @else
                <div class="section-heading"><div><p class="eyebrow">{{ $preview['file_name'] }}</p><h2>Validation preview</h2><p>{{ $preview['counts']['processed'] }} rows checked. Review rejection and conflict reasons before confirming.</p></div></div>
                <div class="result-grid compact">
                    <div><strong>{{ $preview['counts']['accepted'] }}</strong><span>Accepted</span></div>
                    <div><strong>{{ $preview['counts']['skipped'] }}</strong><span>Skipped</span></div>
                    <div><strong>{{ $preview['counts']['rejected'] }}</strong><span>Rejected</span></div>
                    <div><strong>{{ $preview['counts']['conflicts'] }}</strong><span>Conflicts</span></div>
                </div>
                @if ($preview['counts']['accepted'] === 0)
                    <div class="import-alert neutral"><strong>No valid records</strong><p>Correct the source file using the reasons below, then upload it again.</p></div>
                @endif
                <div class="import-table-wrap">
                    <table class="import-table"><thead><tr><th>Row</th><th>Name</th><th>Email</th><th>ID / role</th><th>Result</th><th>Reason</th></tr></thead>
                    <tbody>@foreach ($preview['rows'] as $row)
                        @php($tone = ['Accepted' => 'success', 'Skipped' => 'review', 'Conflict' => 'review', 'Rejected' => 'danger'][$row['result']] ?? '')
                        <tr><td>{{ $row['row'] }}</td><td><strong>{{ $row['name'] }}</strong></td><td>{{ $row['email'] ?: '—' }}</td><td>{{ $row['identifier'] }}</td><td><span class="badge {{ $tone }}">{{ $row['result'] }}</span></td><td>{{ $row['reason'] }}</td></tr>
                    @endforeach</tbody></table>
                </div>
                <div class="form-actions split">
                    <form method="post" action="{{ route('admin.imports.reset') }}">@csrf
                        <button class="btn secondary" type="submit">Start over</button>
                    </form>
                    <form method="post" action="{{ route('admin.imports.confirm') }}" onsubmit="this.querySelector('button[type=submit]').disabled=true;this.querySelector('button[type=submit]').textContent='Creating accounts…'">@csrf
                        <button class="btn" type="submit" @disabled($preview['counts']['accepted'] === 0)>Confirm {{ $preview['counts']['accepted'] }} accepted accounts</button>
                    </form>
                </div>
            @endif
        </section>
    </div>
@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const type = document.querySelector('#accountType');
    const template = document.querySelector('#templateLink');
    const label = document.querySelector('#fileLabel');
    const input = document.querySelector('#roster');
    const dropzone = document.querySelector('#dropzone');
    if (!type) return;
    const sync = () => {
        const staff = type.value === 'Staff';
        template.href = staff ? @json(route('admin.imports.template', 'staff')) : @json(route('admin.imports.template', 'students'));
        template.textContent = staff ? 'Download staff template' : 'Download student template';
        label.textContent = staff ? 'Staff: full_name, email, role' : 'Student: student_id, full_name, email, course_code, semester';
    };
    type.addEventListener('change', sync); sync();
    input.addEventListener('change', () => { if (input.files[0]) label.textContent = `${input.files[0].name} · ${(input.files[0].size / 1024).toFixed(1)} KB`; });
    ['dragenter','dragover'].forEach(name => dropzone.addEventListener(name, event => { event.preventDefault(); dropzone.classList.add('dragging'); }));
    ['dragleave','drop'].forEach(name => dropzone.addEventListener(name, event => { event.preventDefault(); dropzone.classList.remove('dragging'); }));
    dropzone.addEventListener('drop', event => { if (event.dataTransfer.files[0]) { input.files = event.dataTransfer.files; input.dispatchEvent(new Event('change')); } });
});
</script>
@endpush
