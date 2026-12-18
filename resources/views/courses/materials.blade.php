{{-- Files shared with the course, and which of them the student assistant may read. Needs $courseId and $materials. --}}
<section class="ms-stack" id="materials" aria-labelledby="materials-title">
    <div>
        <h3 id="materials-title">Course materials</h3>
        <p class="ms-muted">Students in this course can download these. The course assistant answers only from the ones you approve.</p>
    </div>

    @if (session('success'))<x-alert tone="success" :title="session('success')" />@endif

    @forelse ($materials as $material)
        <article class="courses-page__project">
            <div>
                <h4><a href="{{ route('materials.show', $material) }}">{{ $material->title }}</a></h4>
                <p class="ms-muted">{{ $material->file_name }} · {{ number_format(max(1, $material->size / 1024)) }} KB</p>
                @if ($material->approved_at && $material->failure)<p class="ms-field__error">{{ $material->failure }}</p>@endif
            </div>
            <div class="courses-page__material-actions">
                @if ($material->approved_at)<x-badge :tone="['ready' => 'success', 'failed' => 'danger'][$material->state] ?? 'info'">Assistant: {{ strtolower(\App\Models\AssistantSource::STATES[$material->state]) }}</x-badge>@endif
                <form method="POST" action="{{ route('professor.materials.update', $material) }}">@csrf @method('PATCH')
                    <input type="hidden" name="approved" value="{{ $material->approved_at ? 0 : 1 }}">
                    <x-button type="submit" variant="secondary">{{ $material->approved_at ? 'Stop the assistant using it' : 'Let the assistant use it' }}</x-button>
                </form>
                <details><summary>Delete</summary>
                    <form method="POST" action="{{ route('professor.materials.destroy', $material) }}">@csrf @method('DELETE')<input type="hidden" name="confirmed" value="1">
                        <x-button type="submit" variant="danger">Delete “{{ \Illuminate\Support\Str::limit($material->title, 40) }}” for everyone</x-button>
                    </form>
                </details>
            </div>
        </article>
    @empty
        <p class="ms-muted">No materials yet.</p>
    @endforelse

    <form method="POST" action="{{ route('professor.materials.store', $courseId) }}" enctype="multipart/form-data" class="ms-stack courses-page__material-form">@csrf
        <x-input id="material-title" name="title" label="Title" maxlength="160" required :value="old('title')" :error="$errors->material->first('title')" />
        <x-input id="material-file" name="file" type="file" label="File" accept=".pdf,.docx,.txt,.md" required help="PDF, Word (.docx) or text, up to 25 MB." :error="$errors->material->first('file')" />
        <label class="courses-page__check"><input type="checkbox" name="approved" value="1" checked> Let the course assistant answer from this file</label>
        <div><x-button type="submit">Add material</x-button></div>
    </form>
</section>
