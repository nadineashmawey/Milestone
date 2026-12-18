<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProblemReportRequest;
use App\Mail\ProblemReportReceived;
use App\Models\ProblemReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class ProblemReportController extends Controller
{
    public function store(StoreProblemReportRequest $request): RedirectResponse
    {
        $helpReportUrl = route('help').'#report';

        try {
            $report = ProblemReport::create([
                ...$request->validated(),
                'user_id' => $request->user()?->id,
                'reference' => ProblemReport::newReference(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return redirect()->to($helpReportUrl)->withInput()->with('report_failed', true);
        }

        // The report is saved already, so a mail problem must not turn it into an error (NFR-25).
        rescue(fn () => Mail::to($report->email)->queue(new ProblemReportReceived($report->reference)));

        return redirect()->to($helpReportUrl)->with('report_sent', [
            'reference' => $report->reference,
            'first_name' => Str::before($report->name, ' '),
            'email' => $report->email,
        ]);
    }
}
