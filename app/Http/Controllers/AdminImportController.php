<?php

namespace App\Http\Controllers;

use App\Models\ApprovedEmailDomain;
use App\Models\AuditLog;
use App\Models\CourseOffering;
use App\Models\CsvImport;
use App\Models\CsvImportRow;
use App\Models\Role;
use App\Models\User;
use App\Services\CourseAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminImportController extends Controller
{
    private const STUDENT_HEADERS = ['student_id', 'full_name', 'email', 'course_code', 'semester'];

    private const STAFF_HEADERS = ['full_name', 'email', 'role'];

    public function reset(Request $request): RedirectResponse
    {
        $request->session()->forget(['import_preview', 'import_result']);

        return redirect()->route('admin.imports');
    }

    public function index(Request $request): View
    {
        return view('admin.imports', [
            'preview' => $request->session()->get('import_preview'),
            'result' => $request->session()->get('import_result'),
            'domains' => ApprovedEmailDomain::where('is_active', true)->pluck('domain')->all() ?: config('demo.university_domains', ['miuegypt.edu.eg']),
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
        if (! $uploaded?->isValid()) {
            return back()->withErrors(['roster' => 'The CSV upload did not complete. Choose the file again.']);
        }

        $path = $uploaded->store('imports', 'local');
        $absolute = $path ? Storage::disk('local')->path($path) : null;
        $contents = $absolute && is_file($absolute) ? file_get_contents($absolute) : false;
        if ($contents === false) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            return back()->withErrors(['roster' => 'The uploaded CSV could not be read.']);
        }
        if (! mb_check_encoding($contents, 'UTF-8')) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['roster' => 'The CSV must use UTF-8 encoding.']);
        }

        $handle = fopen($absolute, 'rb');
        $headers = fgetcsv($handle) ?: [];
        if (isset($headers[0])) {
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
        }
        $headers = array_map(fn ($value) => strtolower(trim((string) $value)), $headers);
        $required = $validated['account_type'] === 'Staff' ? self::STAFF_HEADERS : self::STUDENT_HEADERS;
        $missing = array_values(array_diff($required, $headers));
        if ($missing !== []) {
            fclose($handle);
            Storage::disk('local')->delete($path);

            return back()->withErrors(['roster' => 'Missing required columns: '.implode(', ', $missing).'.']);
        }

        $map = array_flip($headers);
        $existing = User::withTrashed()->get(['email', 'student_id']);
        $knownEmails = $existing->pluck('email')->map(fn ($v) => strtolower($v))->flip()->all();
        $knownIds = $existing->pluck('student_id')->filter()->map(fn ($v) => strtolower((string) $v))->flip()->all();
        $seenEmails = $seenIds = $rows = [];
        $counts = ['processed' => 0, 'accepted' => 0, 'skipped' => 0, 'rejected' => 0, 'conflicts' => 0];
        $rowNumber = 1;
        while (($csvRow = fgetcsv($handle)) !== false && count($rows) < 500) {
            $rowNumber++;
            if (count(array_filter($csvRow, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }
            $values = [];
            foreach ($required as $key) {
                $values[$key] = trim((string) ($csvRow[$map[$key]] ?? ''));
            }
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
            if ($email !== '') {
                $seenEmails[$email] = $values;
            }
            if (($values['student_id'] ?? '') !== '') {
                $seenIds[strtolower($values['student_id'])] = $values;
            }
        }
        fclose($handle);
        $import = DB::transaction(function () use ($request, $validated, $uploaded, $path, $rows, $counts): CsvImport {
            $import = CsvImport::create([
                'uploaded_by' => $request->user()->id,
                'type' => strtolower($validated['account_type']),
                'original_name' => $uploaded->getClientOriginalName(),
                'stored_path' => $path,
                'status' => 'previewed',
                'processed_count' => $counts['processed'],
                'accepted_count' => $counts['accepted'],
                'skipped_count' => $counts['skipped'],
                'rejected_count' => $counts['rejected'],
                'conflict_count' => $counts['conflicts'],
            ]);
            foreach ($rows as $row) {
                $import->rows()->create([
                    'row_number' => $row['row'],
                    'result' => strtolower($row['result']),
                    'reason' => $row['reason'],
                    'payload' => $row['values'],
                ]);
            }
            AuditLog::record($request->user(), 'csv.previewed', $import, $counts);

            return $import;
        });
        $preview = compact('path', 'rows', 'counts') + ['import_id' => $import->id, 'account_type' => $validated['account_type'], 'file_name' => $uploaded->getClientOriginalName()];
        $request->session()->put('import_preview', $preview);
        $request->session()->forget('import_result');

        return redirect()->route('admin.imports');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $preview = $request->session()->get('import_preview');
        if (! $preview) {
            if ($request->session()->has('import_result')) {
                return redirect()->route('admin.imports');
            }

            return redirect()->route('admin.imports')->withErrors(['roster' => 'Upload and validate a CSV before confirming the import.']);
        }
        $import = CsvImport::with('rows')->whereKey($preview['import_id'])->where('uploaded_by', $request->user()->id)->first();
        if (! $import) {
            $request->session()->forget('import_preview');

            return redirect()->route('admin.imports')->withErrors(['roster' => 'This import preview is no longer available. Upload the CSV again.']);
        }
        if ($import->status !== 'previewed') {
            $request->session()->forget('import_preview');

            return redirect()->route('admin.imports')->with('import_result', [
                'account_type' => $preview['account_type'],
                'processed' => $import->processed_count,
                'accepted' => $import->accepted_count,
                'skipped' => $import->skipped_count,
                'rejected' => $import->rejected_count,
                'conflicts' => $import->conflict_count,
            ]);
        }
        $accepted = $import->rows->where('result', 'accepted');
        $resultCounts = DB::transaction(function () use ($request, $preview, $import, $accepted): array {
            $created = 0;
            $newConflicts = 0;
            foreach ($accepted as $importRow) {
                $row = $importRow->payload;
                $duplicate = User::withTrashed()->where('email', strtolower($row['email']))
                    ->when(! empty($row['student_id']), fn ($query) => $query->orWhere('student_id', $row['student_id']))
                    ->exists();
                if ($duplicate) {
                    $importRow->update([
                        'result' => 'conflict',
                        'reason' => 'This email or student ID was created after preview. Review it from the roster queue.',
                    ]);
                    $newConflicts++;

                    continue;
                }
                $roleLabel = $preview['account_type'] === 'Staff' ? $row['role'] : 'Student';
                [$first, $last] = array_pad(explode(' ', trim($row['full_name']), 2), 2, '');
                $user = User::create([
                    'name' => $row['full_name'], 'first_name' => $first, 'last_name' => $last,
                    'email' => strtolower($row['email']), 'student_id' => $row['student_id'] ?? null,
                    'role' => $roleLabel, 'status' => 'active', 'project_type' => 'independent',
                    'password' => Hash::make(Str::password(24)),
                ]);
                $role = Role::firstOrCreate(['name' => strtolower($roleLabel)], ['label' => $roleLabel]);
                $user->roles()->attach($role, ['assigned_by' => $request->user()->id]);
                if ($roleLabel === 'Student') {
                    app(CourseAccess::class)->enrol($user, $row['course_code'] ?? null, $row['semester'] ?? null);
                }
                $importRow->update(['resolution' => 'approved', 'resolved_by' => $request->user()->id, 'resolved_at' => now()]);
                $created++;
            }
            $import->update([
                'status' => 'confirmed', 'confirmed_at' => now(),
                'accepted_count' => $created,
                'conflict_count' => $import->conflict_count + $newConflicts,
            ]);
            AuditLog::record($request->user(), 'csv.confirmed', $import, [
                'accepted' => $created, 'skipped' => $preview['counts']['skipped'],
                'rejected' => $preview['counts']['rejected'], 'conflicts' => $preview['counts']['conflicts'] + $newConflicts,
            ]);

            return [
                'processed' => $import->processed_count,
                'accepted' => $created,
                'skipped' => $preview['counts']['skipped'],
                'rejected' => $preview['counts']['rejected'],
                'conflicts' => $preview['counts']['conflicts'] + $newConflicts,
                'account_type' => $preview['account_type'],
            ];
        });
        Storage::disk('local')->delete($preview['path']);
        $request->session()->put('import_result', $resultCounts);
        $request->session()->forget('import_preview');

        return redirect()->route('admin.imports');
    }

    public function conflicts(): JsonResponse
    {
        return response()->json(CsvImportRow::with('import:id,original_name,type,created_at')
            ->where('result', 'conflict')->whereNull('resolved_at')->latest()->paginate(25));
    }

    public function resolveConflict(Request $request, CsvImportRow $row): JsonResponse
    {
        abort_if($row->result !== 'conflict' || $row->resolved_at, 422, 'This row is not an unresolved conflict.');
        $data = $request->validate([
            'resolution' => ['required', 'in:approved,rejected,matched'],
            'match_user_id' => ['nullable', 'required_if:resolution,matched', 'exists:users,id'],
            'email' => ['nullable', 'email', 'max:190'],
            'student_id' => ['nullable', 'string', 'max:30'],
        ]);

        DB::transaction(function () use ($request, $row, $data): void {
            if ($data['resolution'] === 'approved') {
                $payload = array_replace($row->payload, array_filter([
                    'email' => $data['email'] ?? null,
                    'student_id' => $data['student_id'] ?? null,
                ], fn ($value) => $value !== null));
                abort_if(User::withTrashed()->where('email', strtolower($payload['email']))->exists(), 422, 'Use a unique email before approving this row.');
                if (! empty($payload['student_id'])) {
                    abort_if(User::withTrashed()->where('student_id', $payload['student_id'])->exists(), 422, 'Use a unique student ID before approving this row.');
                }
                $roleLabel = $row->import->type === 'staff' ? $payload['role'] : 'Student';
                [$first, $last] = array_pad(explode(' ', trim($payload['full_name']), 2), 2, '');
                $user = User::create([
                    'name' => $payload['full_name'], 'first_name' => $first, 'last_name' => $last,
                    'email' => strtolower($payload['email']), 'student_id' => $payload['student_id'] ?? null,
                    'role' => $roleLabel, 'status' => 'active', 'project_type' => 'independent',
                    'password' => Hash::make(Str::password(24)),
                ]);
                $role = Role::firstOrCreate(['name' => strtolower($roleLabel)], ['label' => $roleLabel]);
                $user->roles()->attach($role, ['assigned_by' => $request->user()->id]);
                if ($roleLabel === 'Student') {
                    app(CourseAccess::class)->enrol($user, $payload['course_code'] ?? null, $payload['semester'] ?? null);
                }
            }
            $row->update(['resolution' => $data['resolution'], 'resolved_by' => $request->user()->id, 'resolved_at' => now()]);
            AuditLog::record($request->user(), 'csv.conflict_resolved', $row, ['resolution' => $data['resolution'], 'match_user_id' => $data['match_user_id'] ?? null]);
        });

        return response()->json($row->fresh());
    }

    private function classify(string $type, array $values, array $knownEmails, array $knownIds, array $seenEmails, array $seenIds): array
    {
        $missing = array_keys(array_filter($values, fn ($value) => $value === ''));
        if ($missing !== []) {
            return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Missing: '.implode(', ', $missing).'.'];
        }
        $email = strtolower($values['email']);
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Invalid email address.'];
        }
        $activeDomains = ApprovedEmailDomain::where('is_active', true)->pluck('domain')->all() ?: config('demo.university_domains', []);
        if (! in_array(Str::afterLast($email, '@'), $activeDomains, true)) {
            return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Email domain is not on the approved university allowlist.'];
        }
        if ($type === 'Staff' && ! in_array($values['role'], ['Professor', 'TA'], true)) {
            return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Staff role must be Professor or TA.'];
        }
        if ($type === 'Students' && ! preg_match('/^[A-Za-z0-9-]{4,20}$/', $values['student_id'])) {
            return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Student ID format is invalid.'];
        }
        if ($type === 'Students' && ! CourseOffering::whereHas('course', fn ($query) => $query->where('code', $values['course_code']))->whereHas('semester', fn ($query) => $query->where('name', $values['semester']))->exists()) {
            return ['bucket' => 'rejected', 'label' => 'Rejected', 'reason' => 'Course code is not offered in the selected semester.'];
        }

        $id = strtolower($values['student_id'] ?? '');
        $fileMatch = $seenEmails[$email] ?? ($id !== '' ? ($seenIds[$id] ?? null) : null);
        if ($fileMatch) {
            $same = strtolower($fileMatch['email']) === $email && ($type === 'Staff' || strtolower($fileMatch['student_id']) === $id) && $fileMatch['full_name'] === $values['full_name'];

            return $same
                ? ['bucket' => 'skipped', 'label' => 'Skipped', 'reason' => 'Identical duplicate row in this file.']
                : ['bucket' => 'conflicts', 'label' => 'Conflict', 'reason' => 'Duplicate email or student ID has conflicting information.'];
        }
        if (isset($knownEmails[$email]) || ($id !== '' && isset($knownIds[$id]))) {
            return ['bucket' => 'conflicts', 'label' => 'Conflict', 'reason' => 'An existing account uses this email or student ID; no data will be overwritten.'];
        }

        return ['bucket' => 'accepted', 'label' => 'Accepted', 'reason' => 'All required values are valid.'];
    }
}
