<?php

namespace App\Http\Controllers;

use App\Models\AssistantSource;
use App\Services\Assistant\CourseAssistant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Throwable;

/** The student course assistant (FR-104 to FR-113). The conversation lives only on the open page. */
class AssistantController extends Controller
{
    public function show(Request $request): View
    {
        return view('assistant.show', [
            'enabled' => config('assistant.enabled'),
            'sources' => AssistantSource::visibleTo($request->user())->searchable()->with('course:id,code,name')->orderBy('kind')->orderBy('title')
                ->get(['id', 'kind', 'title', 'project_id', 'course_id']),
        ]);
    }

    public function ask(Request $request, CourseAssistant $assistant): JsonResponse
    {
        $question = trim($request->validate(['question' => ['required', 'string', 'min:3', 'max:500']])['question']);
        // A slow answer must not hold the session, so the student's other tabs keep working (FR-112).
        $request->session()->save();
        set_time_limit(config('assistant.timeout') * 2 + 60);
        try {
            $result = config('assistant.enabled') ? $assistant->ask($request->user(), $question) : ['state' => 'error'];
        } catch (Throwable $exception) {
            // Only what kind of failure it was: the message could hold the question or a document (FR-110).
            Log::warning('The course assistant could not answer: '.class_basename($exception).'.');
            $result = ['state' => 'error'];
        }

        return response()->json($result, $result['state'] === 'error' ? 503 : 200)->header('Cache-Control', 'no-store, private');
    }
}
