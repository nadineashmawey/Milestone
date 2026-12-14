<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminImportController extends Controller
{
    private const STUDENT_HEADERS = ['student_id', 'full_name', 'email', 'course_code', 'semester'];
    private const STAFF_HEADERS = ['full_name', 'email', 'role'];

    public function index(Request $request): View
    {
        return view('admin.imports', [
            'preview' => $request->session()->get('import_preview'),
            'result' => $request->session()->get('import_result'),
            'domains' => config('demo.university_domains', ['miuegypt.edu.eg']),
        ]);
    }

    public function template(string $type): StreamedResponse
    {
        $headers = $type === 'staff' ? self::STAFF_HEADERS : self::STUDENT_HEADERS;
        $sample = $type === 'staff'
            ? ['Dr. Mona Adel', 'mona.adel@miuegypt.edu.eg', 'Professor']
            : ['20261234', 'Mariam Adel', 'mariam.adel@miuegypt.edu.eg', 'CS 490', 'Fall 2026'];

        return response()->streamDownload(function () use ($headers, $sample): void {
            $output = fopen('php://output', 'wb');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers);
            fputcsv($output, $sample);
            fclose($output);
        }, "milestone-{$type}-template.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'account_type' => ['required', 'in:Students,Staff'],
            'roster' => ['required', 'file', 'max:5120', function (string $attribute, mixed $file, \Closure $fail): void {
                if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
                    $fail('Choose a CSV file. Other file formats are not accepted.');
                }
            }],
        ]);
        $uploaded = $request->file('roster');
        if (! $uploaded?->isValid()) return back()->withErrors(['roster' => 'The CSV upload did not complete. Choose the file again.']);

        $path = $uploaded->store('imports', 'local');
        $absolute = $path ? Storage::disk('local')->path($path) : null;
        $contents = $absolute && is_file($absolute) ? file_get_contents($absolute) : false;
        if ($contents === false) {
            if ($path) Storage::disk('local')->delete($path);
            return back()->withErrors(['roster' => 'The uploaded CSV could not be read.']);
        }
        if (! mb_check_encoding($contents, 'UTF-8')) {
            Storage::disk('local')->delete($path);
            return back()->withErrors(['roster' => 'The CSV must use UTF-8 encoding.']);
        }

        $handle = fopen($absolute, 'rb');
        $headers = fgetcsv($handle) ?: [];
        if (isset($headers[0])) $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), $headers);
        $required = $validated['account_type'] === 'Staff' ? self::STAFF_HEADERS : self::STUDENT_HEADERS;
        $missing = array_values(array_diff($required, $headers));
        if ($missing !== []) {
            fclose($handle);
            Storage::disk('local')->delete($path);
            return back()->withErrors(['roster' => 'Missing required columns: '.implode(', ', $missing).'.']);
        }

        $map = array_flip($headers);
        $existing = collect($request->session()->get('admin_demo.users', $this->defaultUsers()));
        $knownEmails = $existing->pluck('email')->map(fn ($v) => strtolower($v))->flip()->all();
        $knownIds = $existing->pluck('student_id')->filter()->map(fn ($v) => strtolower((string) $v))->flip()->all();
        $seenEmails = $seenIds = $rows = [];
        $counts = ['processed' => 0, 'accepted' => 0, 'skipped' => 0, 'rejected' => 0, 'conflicts' => 0];
        $rowNumber = 1;
        while (($csvRow = fgetcsv($handle)) !== false && count($rows) < 500) {
            $rowNumber++;
            if (count(array_filter($csvRow, fn ($value) => trim((string) $value) !== '')) === 0) continue;
            $values = [];
            foreach ($required as $key) $values[$key] = trim((string) ($csvRow[$map[$key]] ?? ''));
            $classification = $this->classify($validated['account_type'], $values, $knownEmails, $knownIds, $seenEmails, $seenIds);
            $counts['processed']++;
            $counts[$classification['bucket']]++;
            $rows[] = [
                'row' => $rowNumber, 'name' => $values['full_name'] ?: 'Missing name',
                'email' => strtolower($values['email'] ?? ''),
                'identifier' => $values['student_id'] ?? ($values['role'] ?? '—'),
                'result' => $classification['label'], 'reason' => $classification['reason'], 'values' => $values,
            ];
            $email = strtolower($values['email'] ?? '');
            if ($email !== '') $seenEmails[$email] = $values;
            if (($values['student_id'] ?? '') !== '') $seenIds[strtolower($values['student_id'])] = $values;
        }
        fclose($handle);
        $preview = compact('path', 'rows', 'counts') + ['account_type' => $validated['account_type'], 'file_name' => $uploaded->getClientOriginalName()];
        $request->session()->put('import_preview', $preview);
        $request->session()->forget('import_result');
        return redirect()->route('admin.imports');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $preview = $request->session()->get('import_preview');
        abort_if(! $preview, 422, 'Upload and validate a CSV before confirming the import.');
        $accepted = collect($preview['rows'])->where('result', 'Accepted')->pluck('values')->values()->all();
        $users = $request->session()->get('admin_demo.users', $this->defaultUsers());
        foreach ($accepted as $row) {
            $users[] = [
                'name' => $row['full_name'], 'email' => strtolower($row['email']),
                'role' => $preview['account_type'] === 'Staff' ? $row['role'] : 'Student',
                'status' => 'Active', 'student_id' => $row['student_id'] ?? null,
                'course_code' => $row['course_code'] ?? null, 'semester' => $row['semester'] ?? null,
            ];
        }
        $request->session()->put('admin_demo.users', $users);
        $audit = $request->session()->get('admin_demo.audit', []);
        array_unshift($audit, [
            'time' => now()->format('M j, Y g:i A'), 'actor' => 'University Admin',
            'action' => 'Imported '.$preview['account_type'], 'target' => $preview['file_name'], 'result' => 'Success',
            'reason' => 'Confirmed valid CSV rows only',
            'details' => count($accepted).' accepted; '.$preview['counts']['skipped'].' skipped; '.$preview['counts']['rejected'].' rejected; '.$preview['counts']['conflicts'].' conflicts',
        ]);
        $request->session()->put('admin_demo.audit', $audit);
        Storage::disk('local')->delete($preview['path']);
        $request->session()->put('import_result', $preview['counts'] + ['account_type' => $preview['account_type']]);
        $request->session()->forget('import_preview');
        return redirect()->route('admin.imports');
    }

    private function classify(string $type, array $values, array $knownEmails, array $knownIds, array $seenEmails, array $seenIds): array
    {
        $missing = array_keys(array_filter($values, fn ($value) => $value === ''));
        if ($missing !== []) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Missing: '.implode(', ', $missing).'.'];
        $email = strtolower($values['email']);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Invalid email address.'];
        if (! in_array(Str::afterLast($email, '@'), config('demo.university_domains', []), true)) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Email domain is not on the approved university allowlist.'];
        if ($type === 'Staff' && ! in_array($values['role'], ['Professor', 'TA'], true)) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Staff role must be Professor or TA.'];
        if ($type === 'Students' && ! preg_match('/^[A-Za-z0-9-]{4,20}$/', $values['student_id'])) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Student ID format is invalid.'];
        if ($type === 'Students' && ! in_array($values['course_code'], ['CS 490', 'CS 342', 'CS 301'], true)) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Course code does not reference an available course.'];
        if ($type === 'Students' && ! in_array($values['semester'], ['Fall 2026', 'Spring 2026', 'Fall 2025'], true)) return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Semester does not reference an available term.'];

        $id = strtolower($values['student_id'] ?? '');
        $fileMatch = $seenEmails[$email] ?? ($id !== '' ? ($seenIds[$id] ?? null) : null);
        if ($fileMatch) {
            $same = strtolower($fileMatch['email']) === $email && ($type === 'Staff' || strtolower($fileMatch['student_id']) === $id) && $fileMatch['full_name'] === $values['full_name'];
            return $same
                ? ['bucket' => 'skipped', 'label' => 'Skipped', 'reason' => 'Identical duplicate row in this file.']
                : ['bucket' => 'conflicts', 'label' => 'Conflict', 'reason' => 'Duplicate email or student ID has conflicting information.'];
        }
        if (isset($knownEmails[$email]) || ($id !== '' && isset($knownIds[$id]))) return ['bucket' => 'conflicts', 'label' => 'Conflict', 'reason' => 'An existing account uses this email or student ID; no data will be overwritten.'];
        return ['bucket' => 'accepted', 'label' => 'Accepted', 'reason' => 'All required values are valid.'];
    }

    private function defaultUsers(): array
    {
        return [
            ['name' => 'Aya Hassan', 'email' => 'aya.hassan@miuegypt.edu.eg', 'role' => 'Student', 'status' => 'Active', 'student_id' => '20230012'],
            ['name' => 'Professor Lee', 'email' => 'lee@miuegypt.edu.eg', 'role' => 'Professor', 'status' => 'Active', 'student_id' => null],
            ['name' => 'Sara Ahmed', 'email' => 'sara.ahmed@miuegypt.edu.eg', 'role' => 'TA', 'status' => 'Active', 'student_id' => null],
        ];
    }
}
