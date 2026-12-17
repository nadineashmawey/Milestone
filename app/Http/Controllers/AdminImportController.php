<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\RosterImportService;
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
    public function index(Request $request, RosterImportService $rosters): View|RedirectResponse
    {
        $accountType = $request->session()->get('import_account_type', 'Students');
        if ($request->boolean('correct')) {
            $oldPreview = $request->session()->get('import_preview');
            $oldResult = $request->session()->get('import_result');
            $accountType = $oldResult['account_type'] ?? $oldPreview['account_type'] ?? $accountType;
            $this->clearImportState($request);
            $request->session()->put('import_account_type', $accountType);
        } elseif ($request->boolean('reset')) {
            $this->clearImportState($request);
        }

        $preview = $request->session()->get('import_preview');
        if (is_array($preview)) {
            $path = $preview['path'] ?? null;
            $file = is_string($path) && Str::startsWith($path, 'imports/') ? Storage::disk('local')->path($path) : null;
            if (! $file || ! is_file($file)) {
                $request->session()->forget('import_preview');

                return redirect()->route('admin.imports')->withErrors(['roster' => 'This saved preview expired. Upload the CSV again.']);
            }
            try {
                $parsed = $rosters->parse($file);
            } catch (\InvalidArgumentException $exception) {
                Storage::disk('local')->delete($path);
                $request->session()->forget('import_preview');

                return redirect()->route('admin.imports')->withErrors(['roster' => $exception->getMessage()]);
            }
            $preview['rows'] = array_map(function (array $row): array {
                unset($row['source_values']);

                return $row;
            }, $parsed['rows']);
            $preview['counts'] = $parsed['counts'];
            $preview['total'] = $parsed['total'];
            $request->session()->put('import_preview', $preview);
        }

        return view('admin.imports', ['preview' => $preview, 'result' => $request->session()->get('import_result'), 'accountType' => $accountType]);
    }

    public function preview(Request $request, RosterImportService $rosters): RedirectResponse
    {
        $request->validate([
            'account_type' => ['required', 'in:Students,Professors,Teaching Assistants'],
            'course' => ['required', 'string', 'max:120'],
            'roster' => ['required', 'file', 'max:5120', function (string $attribute, mixed $file, \Closure $fail): void {
                if (! in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true)) {
                    $fail('Please choose a .csv file.');
                }
            }],
        ]);
        $uploaded = $request->file('roster');
        if (! $uploaded || ! $uploaded->isValid()) {
            return back()->withErrors(['roster' => 'The CSV upload did not complete. Please choose the file again.']);
        }
        $path = $uploaded->store('imports', 'local');
        if (! $path) {
            return back()->withErrors(['roster' => 'The CSV could not be saved. Check server storage permissions and try again.']);
        }

        $previous = $request->session()->pull('import_preview');
        if (is_array($previous) && is_string($previous['path'] ?? null)) {
            Storage::disk('local')->delete($previous['path']);
        }
        $previousResult = $request->session()->pull('import_result');
        if (is_array($previousResult) && is_string($previousResult['failed_path'] ?? null)) {
            Storage::disk('local')->delete($previousResult['failed_path']);
        }
        try {
            $parsed = $rosters->parse(Storage::disk('local')->path($path));
        } catch (\InvalidArgumentException $exception) {
            Storage::disk('local')->delete($path);

            return back()->withErrors(['roster' => $exception->getMessage()])->withInput();
        }

        $request->session()->put('import_preview', [
            'path' => $path,
            'account_type' => $request->input('account_type'),
            'course' => $request->input('course'),
            'rows' => array_map(function (array $row): array {
                unset($row['source_values']);

                return $row;
            }, $parsed['rows']),
            'counts' => $parsed['counts'],
            'total' => $parsed['total'],
        ]);
        $request->session()->put('import_account_type', $request->input('account_type'));
        $request->session()->forget('import_result');

        return redirect()->route('admin.imports');
    }

    public function failedRows(Request $request, RosterImportService $rosters): StreamedResponse|RedirectResponse
    {
        $preview = $request->session()->get('import_preview');
        $result = $request->session()->get('import_result');
        $path = $preview['path'] ?? $result['failed_path'] ?? null;
        if (! is_string($path) || ! Str::startsWith($path, 'imports/') || ! is_file(Storage::disk('local')->path($path))) {
            return redirect()->route('admin.imports')->withErrors(['roster' => 'There are no failed rows to download.']);
        }
        $parsed = $rosters->parse(Storage::disk('local')->path($path));
        $failed = array_values(array_filter($parsed['rows'], fn (array $row) => $row['result'] === 'Invalid'));
        if ($failed === []) {
            return redirect()->route('admin.imports')->withErrors(['roster' => 'There are no rows to fix.']);
        }

        return response()->streamDownload(function () use ($parsed, $failed): void {
            $output = fopen('php://output', 'wb');
            $headers = $parsed['headers'];
            $indexes = [];
            foreach ($headers as $index => $header) {
                $key = strtolower(trim((string) $header));
                if (! isset($indexes[$key])) {
                    $indexes[$key] = $index;
                }
            }
            foreach (['status', 'reason', '_safe_fields'] as $metadata) {
                if (! isset($indexes[$metadata])) {
                    $indexes[$metadata] = count($headers);
                    $headers[] = $metadata;
                }
            }
            fputcsv($output, array_map([$this, 'safeCsvCell'], $headers));
            foreach ($failed as $row) {
                $values = array_pad($row['source_values'], count($headers), '');
                $escapedFields = [];
                foreach ($parsed['headers'] as $index => $header) {
                    $original = (string) ($values[$index] ?? '');
                    $values[$index] = $this->safeCsvCell($original);
                    if ($values[$index] !== $original) {
                        $escapedFields[(string) $index] = hash_hmac('sha256', $index."\0".$values[$index], (string) config('app.key'));
                    }
                }
                foreach (['status' => $row['result'], 'reason' => $row['reason']] as $field => $value) {
                    $safe = $this->safeCsvCell($value);
                    if ($safe !== $value) {
                        $index = $indexes[$field];
                        $escapedFields[(string) $index] = hash_hmac('sha256', $index."\0".$safe, (string) config('app.key'));
                    }
                    $values[$indexes[$field]] = $safe;
                }
                $values[$indexes['_safe_fields']] = json_encode($escapedFields, JSON_THROW_ON_ERROR);
                fputcsv($output, array_slice($values, 0, count($headers)));
            }
            fclose($output);
        }, 'import-failed-rows.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function confirm(Request $request, RosterImportService $rosters): RedirectResponse
    {
        $request->validate(['duplicate_mode' => ['required', 'in:Skip existing,Update existing']]);
        $preview = $this->savedPreview($request);
        if ($preview instanceof RedirectResponse) {
            return $preview;
        }
        $path = $preview['path'];
        $file = Storage::disk('local')->path($path);
        try {
            $parsed = $rosters->parse($file);
        } catch (\InvalidArgumentException $exception) {
            Storage::disk('local')->delete($path);
            $request->session()->forget('import_preview');

            return redirect()->route('admin.imports')->withErrors(['roster' => $exception->getMessage()]);
        }

        $updateMode = $request->input('duplicate_mode') === 'Update existing';
        $updatable = array_filter($parsed['records'], fn (array $record) => $record['existing_user_id'] !== null && $record['updatable']);
        if ($parsed['counts']['valid'] === 0 && (! $updateMode || $updatable === [])) {
            return redirect()->route('admin.imports')->withErrors(['import' => 'Nothing would be created or updated with this choice. Correct invalid rows or choose Update existing when changes are available.']);
        }

        $role = match ($preview['account_type']) {
            'Professors' => 'Professor',
            'Teaching Assistants' => 'TA',
            default => 'Student',
        };
        $result = DB::transaction(function () use ($parsed, $updateMode, $role, $preview) {
            $created = 0;
            $updated = 0;
            $skipped = $parsed['counts']['repeated_in_file'];
            $failed = $parsed['counts']['invalid'];
            foreach ($parsed['records'] as $record) {
                if ($record['existing_user_id'] !== null) {
                    if ($updateMode && $record['updatable']) {
                        $user = User::query()->lockForUpdate()->find($record['existing_user_id']);
                        if (! $user) {
                            $skipped++;

                            continue;
                        }
                        $emailOwner = User::query()->whereRaw('LOWER(email) = ?', [$record['email']])->whereKeyNot($user->id)->exists();
                        $idOwner = User::query()->where('university_id', $record['university_id'])->whereKeyNot($user->id)->exists();
                        if ($emailOwner || $idOwner) {
                            $skipped++;

                            continue;
                        }
                        $user->forceFill([
                            'name' => $record['name'],
                            'first_name' => $record['first_name'],
                            'last_name' => $record['last_name'],
                            'email' => $record['email'],
                            'university_id' => $record['university_id'],
                        ])->save();
                        $updated++;
                    } else {
                        $skipped++;
                    }

                    continue;
                }

                $emailOwner = User::query()->whereRaw('LOWER(email) = ?', [$record['email']])->exists();
                $idOwner = User::query()->where('university_id', $record['university_id'])->exists();
                if ($emailOwner || $idOwner) {
                    $skipped++;

                    continue;
                }
                User::create([
                    'name' => $record['name'],
                    'first_name' => $record['first_name'],
                    'last_name' => $record['last_name'],
                    'university_id' => $record['university_id'],
                    'email' => $record['email'],
                    'password' => Hash::make(Str::random(48)),
                    'role' => $role,
                    'project_type' => 'miu',
                ]);
                $created++;
            }

            return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'failed' => $failed, 'account_type' => $preview['account_type'], 'course' => $preview['course']];
        });

        $result['failed_path'] = $result['failed'] > 0 ? $path : null;
        if ($result['failed'] === 0) {
            Storage::disk('local')->delete($path);
        }
        $request->session()->put('import_result', $result);
        $request->session()->put('import_account_type', $preview['account_type']);
        $request->session()->forget('import_preview');

        return redirect()->route('admin.imports');
    }

    private function savedPreview(Request $request): array|RedirectResponse
    {
        $preview = $request->session()->get('import_preview');
        if (! is_array($preview) || ! is_string($preview['path'] ?? null) || ! Str::startsWith($preview['path'], 'imports/')) {
            return redirect()->route('admin.imports')->withErrors(['roster' => 'Upload and validate a CSV before continuing.']);
        }
        if (! is_file(Storage::disk('local')->path($preview['path']))) {
            $request->session()->forget('import_preview');

            return redirect()->route('admin.imports')->withErrors(['roster' => 'This import preview expired. Upload the CSV again.']);
        }

        return $preview;
    }

    private function safeCsvCell(mixed $value): string|int
    {
        $value = (string) $value;
        if (preg_match('/^[\s\x00-\x1F]*[=+\-@]/u', $value)) {
            return "'".$value;
        }

        return $value;
    }

    private function clearImportState(Request $request): void
    {
        $preview = $request->session()->pull('import_preview');
        $result = $request->session()->pull('import_result');
        foreach ([$preview['path'] ?? null, $result['failed_path'] ?? null] as $path) {
            if (is_string($path) && Str::startsWith($path, 'imports/')) {
                Storage::disk('local')->delete($path);
            }
        }
    }
}
