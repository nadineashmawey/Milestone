<?php

namespace App\Http\Controllers;

use App\Jobs\IndexAssistantSource;
use App\Models\AssistantSource;
use App\Models\AuditLog;
use App\Models\Course;
use App\Services\Assistant\SourceLibrary;
use App\Services\Assistant\TextExtractor;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Course materials a professor shares with the course. The assistant reads only the ones they approve (FR-105). */
class CourseMaterialController extends Controller
{
    public function store(Request $request, Course $course): RedirectResponse
    {
        $this->authorizeCourse($request, $course);
        $data = $request->validateWithBag('material', [
            'title' => ['required', 'string', 'max:160'],
            'file' => ['required', 'file', 'max:25600', 'mimes:pdf,docx,txt,md', 'extensions:'.implode(',', TextExtractor::TYPES)],
            'approved' => ['nullable', 'boolean'],
        ], ['file.*' => 'Choose a PDF, Word (.docx) or text file of up to 25 MB.']);
        $file = $request->file('file');
        $content = $file->getContent();
        $approved = $request->boolean('approved');
        $source = AssistantSource::create([
            'kind' => 'material', 'course_id' => $course->id, 'title' => $data['title'], 'file_name' => mb_substr($file->getClientOriginalName(), -200),
            'mime' => $file->getMimeType(), 'size' => strlen($content), 'content' => $content, 'revision' => hash('sha256', $content),
            'uploaded_by' => $request->user()->id, 'approved_by' => $approved ? $request->user()->id : null, 'approved_at' => $approved ? now() : null,
        ]);
        AuditLog::record($request->user(), 'material.added', $source, ['title' => $source->title, 'approved' => $approved]);
        $this->index($source);

        return back()->with('success', 'Added “'.$source->title.'”.'.($approved ? ' The assistant can use it once it has been read.' : ''));
    }

    public function update(Request $request, AssistantSource $source): RedirectResponse
    {
        $this->authorizeMaterial($request, $source);
        $approved = $request->boolean('approved');
        // Taking approval away works at once: the next answer can't use it, even before the index is cleaned up.
        $source->update(['approved_by' => $approved ? $request->user()->id : null, 'approved_at' => $approved ? now() : null, 'state' => 'pending', 'failure' => null, 'indexed_revision' => null]);
        AuditLog::record($request->user(), $approved ? 'material.approved' : 'material.withdrawn', $source, ['title' => $source->title]);
        $this->index($source);

        return back()->with('success', $approved ? 'The assistant can use “'.$source->title.'” once it has been read.' : 'The assistant no longer uses “'.$source->title.'”.');
    }

    public function destroy(Request $request, AssistantSource $source, SourceLibrary $library): RedirectResponse
    {
        $this->authorizeMaterial($request, $source);
        $request->validate(['confirmed' => ['accepted']]);
        AuditLog::record($request->user(), 'material.deleted', $source, ['title' => $source->title]);
        $library->forget($source->id);

        return back()->with('success', 'Deleted “'.$source->title.'”.');
    }

    /** The original file, for the course's students, TAs and professor. */
    public function show(Request $request, AssistantSource $source): Response
    {
        $user = $request->user();
        abort_unless($source->kind === 'material' && ($user->status ?? 'active') === 'active' && (
            $source->course->members()->where('users.id', $user->id)->exists()
            || Course::forProfessor($user)->whereKey($source->course_id)->exists()), 404);
        $name = preg_replace('/[^\w .()-]+/u', '_', $source->file_name);

        return response($source->content)->withHeaders([
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
            'Content-Disposition' => "attachment; filename=\"".preg_replace('/[^\x20-\x7E]/', '_', $name)."\"; filename*=UTF-8''".rawurlencode($name),
        ]);
    }

    private function index(AssistantSource $source): void
    {
        if (config('assistant.enabled')) {
            rescue(fn () => IndexAssistantSource::dispatch($source->id)); // adding a file works even when the assistant is down
        }
    }

    private function authorizeMaterial(Request $request, AssistantSource $source): void
    {
        abort_unless($source->kind === 'material', 404);
        $this->authorizeCourse($request, $source->course);
    }

    private function authorizeCourse(Request $request, Course $course): void
    {
        abort_unless(Navigation::normalise((string) $request->user()->role) === 'professor'
            && Course::forProfessor($request->user())->whereKey($course->id)->exists(), 403);
    }
}
