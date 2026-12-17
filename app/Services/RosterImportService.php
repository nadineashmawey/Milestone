<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class RosterImportService
{
    private const PREVIEW_LIMIT = 5000;

    private const ROW_LIMIT = 5000;

    /**
     * @return array{records: list<array<string, mixed>>, rows: list<array<string, mixed>>, counts: array{valid: int, already_exists: int, repeated_in_file: int, invalid: int, updatable: int}, total: int, headers: list<string>}
     */
    public function parse(string $file): array
    {
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            throw new \InvalidArgumentException('The uploaded CSV could not be read.');
        }

        try {
            $headers = fgetcsv($handle);
            if (! is_array($headers)) {
                throw new \InvalidArgumentException('The CSV is empty. Add a header row and at least one account.');
            }
            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($headers[0] ?? ''));
            $normalizedHeaders = array_map(fn ($header) => strtolower(trim((string) $header, " \t\n\r\0\x0B\"")), $headers);
            $headerMap = [];
            foreach ($normalizedHeaders as $index => $header) {
                if ($header !== '' && ! isset($headerMap[$header])) {
                    $headerMap[$header] = $index;
                }
            }

            $required = ['first_name', 'last_name', 'email', 'university_id'];
            if (array_diff($required, array_keys($headerMap))) {
                throw new \InvalidArgumentException('Required columns: first_name, last_name, email, university_id.');
            }

            $rawRows = [];
            while (($row = fgetcsv($handle)) !== false) {
                if (count($rawRows) >= self::ROW_LIMIT) {
                    throw new \InvalidArgumentException('This CSV has more than 5,000 rows. Split it into smaller files and import them separately.');
                }
                $sourceValues = array_pad(array_slice($row, 0, count($headers)), count($headers), '');
                $escapedFields = [];
                if (isset($headerMap['_safe_fields'])) {
                    $decoded = json_decode((string) ($sourceValues[$headerMap['_safe_fields']] ?? '{}'), true);
                    if (is_array($decoded)) {
                        $escapedFields = $decoded;
                    }
                }
                foreach ($normalizedHeaders as $column => $header) {
                    $cell = (string) ($sourceValues[$column] ?? '');
                    $signature = $escapedFields[(string) $column] ?? null;
                    $expected = hash_hmac('sha256', $column."\0".$cell, (string) config('app.key'));
                    if (is_string($signature) && hash_equals($expected, $signature) && str_starts_with($cell, "'")) {
                        $sourceValues[$column] = substr((string) $sourceValues[$column], 1);
                    }
                }
                $value = fn (string $key) => trim((string) ($sourceValues[$headerMap[$key]] ?? ''));
                $first = $value('first_name');
                $last = $value('last_name');
                $rawRows[] = [
                    'first_name' => $first,
                    'last_name' => $last,
                    'name' => trim($first.' '.$last),
                    'email' => strtolower($value('email')),
                    'university_id' => $value('university_id'),
                    'source_values' => $sourceValues,
                ];
            }
            if ($rawRows === []) {
                throw new \InvalidArgumentException('The CSV has no account rows to import.');
            }

            $emails = array_values(array_unique(array_column($rawRows, 'email')));
            $ids = array_values(array_unique(array_column($rawRows, 'university_id')));
            $existingEmails = User::query()->whereIn(DB::raw('LOWER(email)'), $emails)->get(['id', 'name', 'first_name', 'last_name', 'email', 'university_id'])
                ->mapWithKeys(fn (User $user) => [strtolower(trim($user->email)) => $user])->all();
            $existingIds = User::query()->whereIn('university_id', $ids)->get(['id', 'name', 'first_name', 'last_name', 'email', 'university_id'])
                ->mapWithKeys(fn (User $user) => [trim((string) $user->university_id) => $user])->all();

            $items = [];
            foreach ($rawRows as $index => $record) {
                $rowNumber = $index + 2;
                $reason = $this->invalidReason($record);
                $emailUser = $existingEmails[$record['email']] ?? null;
                $idUser = $existingIds[$record['university_id']] ?? null;
                $user = null;
                $conflict = false;
                if ($reason === null) {
                    if ($idUser && $emailUser && $idUser->id !== $emailUser->id) {
                        $reason = 'University ID and email belong to different accounts.';
                        $conflict = true;
                    } elseif ($idUser) {
                        $user = $idUser;
                    } elseif ($emailUser) {
                        // A different email owner with this ID would be a collision even when ID is primary.
                        $reason = 'Email belongs to an account with a different university ID.';
                        $conflict = true;
                    }
                }

                $items[] = [
                    'row' => $rowNumber,
                    'record' => $record,
                    'user' => $user,
                    'email_user' => $emailUser,
                    'id_user' => $idUser,
                    'reason' => $reason,
                    'status' => $reason === null ? ($user ? 'Already exists' : 'Valid') : 'Invalid',
                    'conflict' => $conflict,
                ];
            }

            // Repeat identity means either normalized email or university ID. Conflicting groups are unsafe as a whole.
            $groups = [];
            foreach ($items as $i => $item) {
                if ($item['status'] === 'Invalid') {
                    continue;
                }
                $groups['email:'.$item['record']['email']][] = $i;
                $groups['id:'.$item['record']['university_id']][] = $i;
            }
            $repeatGroups = [];
            foreach ($groups as $indices) {
                $indices = array_values(array_unique($indices));
                if (count($indices) > 1) {
                    $repeatGroups[] = $indices;
                }
            }
            // Merge overlapping identity groups so cross-linked email/ID repeats are treated together.
            $components = [];
            foreach ($repeatGroups as $group) {
                $matches = [];
                foreach ($components as $key => $component) {
                    if (array_intersect($component, $group)) {
                        $matches[] = $key;
                    }
                }
                if ($matches === []) {
                    $components[] = $group;

                    continue;
                }
                $base = array_shift($matches);
                $components[$base] = array_values(array_unique(array_merge($components[$base], $group)));
                foreach (array_reverse($matches) as $key) {
                    $components[$base] = array_values(array_unique(array_merge($components[$base], $components[$key])));
                    array_splice($components, $key, 1);
                }
            }

            foreach ($components as $component) {
                sort($component);
                $validRows = array_values(array_filter($component, fn ($i) => $items[$i]['status'] !== 'Invalid'));
                $signatures = [];
                foreach ($validRows as $i) {
                    $record = $items[$i]['record'];
                    $signatures[] = json_encode([$record['first_name'], $record['last_name'], $record['email'], $record['university_id']], JSON_THROW_ON_ERROR);
                }
                if (count(array_unique($signatures)) > 1) {
                    foreach ($validRows as $i) {
                        $items[$i]['status'] = 'Invalid';
                        $items[$i]['reason'] = 'Repeated identity has conflicting data; review every matching row.';
                    }
                } elseif (count($validRows) > 1) {
                    $first = $validRows[0];
                    foreach (array_slice($validRows, 1) as $i) {
                        $items[$i]['status'] = 'Repeated in file';
                        $items[$i]['reason'] = 'Same as row '.$items[$first]['row'].'.';
                    }
                }
            }

            $counts = ['valid' => 0, 'already_exists' => 0, 'repeated_in_file' => 0, 'invalid' => 0, 'updatable' => 0];
            $records = [];
            $rows = [];
            foreach ($items as $item) {
                $status = $item['status'];
                if ($status === 'Valid') {
                    $counts['valid']++;
                } elseif ($status === 'Already exists') {
                    $counts['already_exists']++;
                } elseif ($status === 'Repeated in file') {
                    $counts['repeated_in_file']++;
                } else {
                    $counts['invalid']++;
                }

                $changes = $status === 'Already exists' ? $this->changes($item['user'], $item['record']) : [];
                if ($changes !== []) {
                    $counts['updatable']++;
                }
                if (in_array($status, ['Valid', 'Already exists'], true)) {
                    $records[] = $item['record'] + [
                        'existing_user_id' => $item['user']?->id,
                        'changes' => $changes,
                        'updatable' => $changes !== [],
                        'source_values' => $item['record']['source_values'],
                    ];
                }
                if (count($rows) < self::PREVIEW_LIMIT) {
                    $rows[] = [
                        'row' => $item['row'],
                        'name' => $item['record']['name'] ?: 'Missing name',
                        'email' => $item['record']['email'] ?: 'Missing email',
                        'university_id' => $item['record']['university_id'] ?: 'Missing ID',
                        'result' => $status,
                        'reason' => $status === 'Valid' ? 'Ready to create.' : ($item['reason'] ?? ($status === 'Already exists' ? 'An account already matches this university ID.' : '')),
                        'changes' => $changes,
                        'updatable' => $changes !== [],
                        'source_values' => $item['record']['source_values'],
                    ];
                }
            }

            return ['records' => $records, 'rows' => $rows, 'counts' => $counts, 'total' => count($items), 'headers' => array_map('strval', $headers)];
        } finally {
            fclose($handle);
        }
    }

    private function invalidReason(array $record): ?string
    {
        foreach (['first_name' => 'First name is required.', 'last_name' => 'Last name is required.', 'email' => 'Email is required.', 'university_id' => 'University ID is required.'] as $field => $message) {
            if ($record[$field] === '') {
                return $message;
            }
        }
        if (mb_strlen($record['first_name']) > 100 || mb_strlen($record['last_name']) > 100 || mb_strlen($record['name']) > 201) {
            return 'Name is too long.';
        }
        if (! filter_var($record['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($record['email']) > 255) {
            return 'Email format is invalid.';
        }
        if (mb_strlen($record['university_id']) > 64) {
            return 'University ID is too long.';
        }

        return null;
    }

    /** @return array<string, array{old: string, new: string}> */
    private function changes(User $user, array $record): array
    {
        $values = [
            'first_name' => ['First name', $user->first_name ?? '', $record['first_name']],
            'last_name' => ['Last name', $user->last_name ?? '', $record['last_name']],
            'email' => ['Email', strtolower($user->email), $record['email']],
            'university_id' => ['University ID', (string) $user->university_id, $record['university_id']],
        ];
        $changes = [];
        foreach ($values as $key => [$label, $old, $new]) {
            if ((string) $old !== (string) $new) {
                $changes[$key] = ['label' => $label, 'old' => (string) $old, 'new' => (string) $new];
            }
        }
        if (trim(($user->first_name ?? '').' '.($user->last_name ?? '')) !== $record['name'] && ($user->first_name === null || $user->last_name === null)) {
            $changes['name'] = ['label' => 'Name', 'old' => $user->name, 'new' => $record['name']];
        }

        return $changes;
    }
}
