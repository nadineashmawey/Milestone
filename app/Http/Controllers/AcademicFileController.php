<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Support\AcademicAccess;
use Illuminate\Http\Request;

class AcademicFileController extends Controller
{
    public function show(Request $request, Attachment $attachment)
    {
        abort_unless(AcademicAccess::reads($request->user(), $attachment->project), 403);
        if (strtolower($request->user()->role) === 'student' && $attachment->version) {
            abort_unless($attachment->version->submission->team->members()->where('users.id', $request->user()->id)->exists(), 403);
        }
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\\/]/', '_', $attachment->name);

        return response($attachment->content)->withHeaders([
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.str_replace(['"', "\r", "\n"], '_', $name).'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }
}
