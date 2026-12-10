<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Models\SyncLog;
use App\Models\SyncChange;
use App\Models\MoodleAbsence;

class SyncHubController extends Controller
{
    private const STATUS_NACHFRAGEBEDARF = 'NACHFRAGEBEDARF';
    private const STATUS_ABGEMELDET_OHNE_ATTEST = 'ABGEMELDET_OHNE_ATTEST';
    private const STATUS_ABGEMELDET_MIT_ATTEST = 'ABGEMELDET_MIT_ATTEST';

    private function mockUrl(string $path): string
    {
        return rtrim(env('MOCK_API_URL', 'http://localhost:8000'), '/') . '/' . ltrim($path, '/');
    }

    private function normalizeAbsenceStatus(?string $status): string
    {
        $raw = strtoupper(trim((string) $status));

        return match ($raw) {
            'EXCUSED', 'ABGEMELDET_MIT_ATTEST' => self::STATUS_ABGEMELDET_MIT_ATTEST,
            'CONFIRMED', 'ABGEMELDET_OHNE_ATTEST' => self::STATUS_ABGEMELDET_OHNE_ATTEST,
            'UNCONFIRMED', 'NACHFRAGEBEDARF' => self::STATUS_NACHFRAGEBEDARF,
            default => self::STATUS_NACHFRAGEBEDARF,
        };
    }

    private function statusForMock(?string $status): string
    {
        return match ($this->normalizeAbsenceStatus($status)) {
            self::STATUS_ABGEMELDET_MIT_ATTEST => 'EXCUSED',
            self::STATUS_ABGEMELDET_OHNE_ATTEST => 'CONFIRMED',
            default => 'UNCONFIRMED',
        };
    }

    private function normalizeAbsenceRecord(array $record): array
    {
        $record['status'] = $this->normalizeAbsenceStatus($record['status'] ?? null);
        return $record;
    }

    private function getMock(string $path, array $query = []): array
    {
        $response = Http::timeout(10)->get($this->mockUrl($path), $query);
        $response->throw();
        return $response->json() ?? [];
    }

    private function moodleMockUrl(): ?string
    {
        $url = config('services.moodle_mock.url');

        return $url ? rtrim($url, '/') . '/api/sync-hub/moodle/absences' : null;
    }

    private function proxyMoodleRequest(string $method, ?string $id = null, array $data = []): JsonResponse
    {
        $url = $this->moodleMockUrl() . ($id !== null ? '/' . rawurlencode($id) : '');
        $response = Http::timeout(60)->send($method, $url, ['json' => $data]);

        return response()->json($response->json(), $response->status());
    }

    private function adminUsername(): string
    {
        return (string) env('SYNC_ADMIN_USERNAME', 'admin');
    }

    private function adminPasswordSalt(): string
    {
        return (string) env('SYNC_ADMIN_PASSWORD_SALT', 'atiw-synchub-salt-v1');
    }

    private function adminPasswordHash(): string
    {
        $plain = (string) env('SYNC_ADMIN_PASSWORD', '');
        if ($plain !== '') {
            return $this->hashAdminPassword($plain);
        }

        return (string) env('SYNC_ADMIN_PASSWORD_HASH', '763b5e533dafa3bc4db758e407ba7acfe187bace83c71ef7f469ac0b272943e6');
    }

    private function hashAdminPassword(string $plain): string
    {
        return hash_hmac('sha256', $plain, $this->adminPasswordSalt());
    }

    private function createAdminToken(): array
    {
        $expires = now()->addHours(12)->timestamp;
        $payload = $this->adminUsername() . '|' . $expires;
        $signature = hash_hmac('sha256', $payload, (string) env('APP_KEY', 'sync-hub'));
        $token = base64_encode($payload . '|' . $signature);

        return [
            'token' => $token,
            'expires_at' => date(DATE_ATOM, $expires),
        ];
    }

    private function readAdminToken(Request $request): string
    {
        return trim((string) $request->bearerToken());
    }

    private function isAdminTokenValid(string $token): bool
    {
        if ($token === '') {
            return false;
        }

        $decoded = base64_decode($token, true);
        if ($decoded === false) {
            return false;
        }

        $parts = explode('|', $decoded);
        if (count($parts) !== 3) {
            return false;
        }

        [$username, $expiresAt, $signature] = $parts;
        if ($username !== $this->adminUsername()) {
            return false;
        }

        if (!ctype_digit($expiresAt) || (int) $expiresAt < time()) {
            return false;
        }

        $expected = hash_hmac('sha256', $username . '|' . $expiresAt, (string) env('APP_KEY', 'sync-hub'));
        return hash_equals($expected, $signature);
    }

    public function adminLogin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $usernameOk = hash_equals($this->adminUsername(), (string) $validated['username']);
        $passwordOk = hash_equals($this->adminPasswordHash(), $this->hashAdminPassword((string) $validated['password']));

        if (!$usernameOk || !$passwordOk) {
            return response()->json(['message' => 'Anmeldung fehlgeschlagen.'], 401);
        }

        return response()->json([
            'authenticated' => true,
            ...$this->createAdminToken(),
        ]);
    }

    public function adminMe(Request $request): JsonResponse
    {
        $valid = $this->isAdminTokenValid($this->readAdminToken($request));
        if (!$valid) {
            return response()->json(['authenticated' => false], 401);
        }

        return response()->json([
            'authenticated' => true,
            'username' => $this->adminUsername(),
        ]);
    }

    public function adminLogout(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    public function sendReminder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'recipient' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
            'entry' => ['required', 'array'],
        ]);

        $entry = $validated['entry'];
        $subject = 'Sync-Hub Erinnerung: Abweichung prüfen';
        $bodyLines = [
            'Bitte folgenden Eintrag prüfen und auf der Zielplattform nachtragen:',
            '',
            'Pseudonym-ID: ' . ($entry['pseudo'] ?? 'n/a'),
            'Klasse: ' . ($entry['className'] ?? 'n/a'),
            'Zeitraum: ' . ($entry['period'] ?? 'n/a'),
            'Szenario: ' . ($entry['status'] ?? 'n/a'),
            'WebUntis Status: ' . ($entry['webuntisStatus'] ?? 'fehlt'),
            'Moodle Status: ' . ($entry['moodleStatus'] ?? 'fehlt'),
            '',
            'Notiz:',
            (string) $validated['message'],
        ];
        $body = implode("\n", $bodyLines);

        $mailAttempted = false;
        $mailSent = false;

        if (filter_var($validated['recipient'], FILTER_VALIDATE_EMAIL)) {
            $mailAttempted = true;
            try {
                Mail::raw($body, function ($mail) use ($validated, $subject) {
                    $mail->to($validated['recipient'])->subject($subject);
                });
                $mailSent = true;
            } catch (\Throwable $e) {
                $mailSent = false;
            }
        }

        SyncLog::create([
            'direction' => 'hub_to_team',
            'source' => 'sync-hub',
            'status' => $mailSent ? 'sent' : 'queued',
            'changes' => 1,
            'message' => 'Erinnerung an ' . $validated['recipient'] . ' für Delta ' . ($entry['pseudo'] ?? 'n/a'),
        ]);

        return response()->json([
            'status' => 'ok',
            'mail_attempted' => $mailAttempted,
            'mail_sent' => $mailSent,
            'message' => $mailSent
                ? 'Erinnerung wurde per E-Mail gesendet.'
                : 'Erinnerung wurde protokolliert. Kein SMTP oder keine E-Mail-Adresse verfügbar.',
        ]);
    }

    public function dashboard(): array
    {
        $dashboard = $this->getMock('/api/dashboard-stats');
        $dashboard['absences'] = array_map(fn (array $item) => $this->normalizeAbsenceRecord($item), $dashboard['absences'] ?? []);
        return $dashboard;
    }

    public function timetable(Request $request): array
    {
        $query = $request->only(['classId', 'teacherId', 'roomId']);
        return $this->getMock('/api/timetable', array_filter($query));
    }

    public function students(Request $request): array
    {
        $query = $request->only(['classId', 'trackCode', 'search']);
        return $this->getMock('/api/students', array_filter($query));
    }

    public function classes(): array
    {
        return $this->getMock('/api/classes');
    }

    public function subjects(): array
    {
        return $this->getMock('/api/subjects');
    }

    public function rooms(): array
    {
        return $this->getMock('/api/rooms');
    }

    public function absences(): array
    {
        $absences = $this->getMock('/api/absences');
        return array_map(fn (array $item) => $this->normalizeAbsenceRecord($item), $absences);
    }

    public function createAbsence(Request $request): array
    {
        $validated = $request->validate([
            'studentName' => ['required', 'string', 'max:150'],
            'className' => ['required', 'string', 'max:50'],
            'date' => ['nullable', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:64'],
        ]);

        $normalizedStatus = $this->normalizeAbsenceStatus($validated['status'] ?? null);
        $mockPayload = $validated;
        $mockPayload['status'] = $this->statusForMock($normalizedStatus);

        $response = Http::timeout(10)->post($this->mockUrl('/api/absences'), $mockPayload);
        $response->throw();
        $created = $this->normalizeAbsenceRecord($response->json() ?? []);

        $log = SyncLog::create(['direction' => 'hub_to_mock', 'source' => 'vue', 'status' => 'synced', 'changes' => 1, 'message' => 'Fehlzeit erstellt']);
        SyncChange::create(['sync_log_id' => $log->id, 'entity_type' => 'absence', 'entity_id' => (string) ($created['id'] ?? ''), 'change_type' => 'created', 'after' => $created]);
        return $created;
    }

    public function createLesson(Request $request): array
    {
        $validated = $request->validate([
            'subjectId' => ['required', 'string'],
            'teacherId' => ['nullable', 'string'],
            'roomId' => ['required', 'string'],
            'classGroupId' => ['required', 'string'],
            'timeSlotId' => ['required', 'string'],
        ]);

        $response = Http::timeout(10)->post($this->mockUrl('/api/timetable/admin/lessons'), $validated);
        $response->throw();
        $created = $response->json() ?? [];

        $log = SyncLog::create(['direction' => 'hub_to_mock', 'source' => 'vue', 'status' => 'synced', 'changes' => 1, 'message' => 'Stunde erstellt']);
        SyncChange::create(['sync_log_id' => $log->id, 'entity_type' => 'lesson', 'entity_id' => (string) ($created['id'] ?? ''), 'change_type' => 'created', 'after' => $created]);
        return $created;
    }

    public function sync(): array
    {
        $dashboard = $this->getMock('/api/dashboard-stats');
        $timetable = $this->getMock('/api/timetable');
        $students = $this->getMock('/api/students');
        $absences = $this->getMock('/api/absences');

        $state = [
            'status' => 'synced',
            'last_sync' => now()->toIso8601String(),
            'source' => 'mock',
            'counts' => [
                'students' => $students['total'] ?? 0,
                'lessons' => count($timetable['lessons'] ?? []),
                'absences' => count($absences),
                'classes' => $dashboard['stats']['totalClasses'] ?? 0,
            ],
        ];

        cache()->put('sync_hub_status', $state, now()->addHour());

        $previous = cache()->get('sync_hub_snapshot');
        $currentAbsences = collect($absences)->keyBy(fn ($item) => (string) ($item['id'] ?? ''))->map(fn ($item) => $item)->all();
        $currentLessons = collect($timetable['lessons'] ?? [])->keyBy(fn ($item) => (string) ($item['id'] ?? ''))->map(fn ($item) => $item)->all();

        $changeLog = null;
        $changeCount = 0;

        if (is_array($previous)) {
            $previousAbsences = $previous['absences'] ?? [];
            $previousLessons = $previous['lessons'] ?? [];
            $changeLog = SyncLog::create([
                'direction' => 'mock_to_hub', 'source' => 'mock', 'status' => 'synced',
                'students' => $state['counts']['students'], 'classes' => $state['counts']['classes'],
                'lessons' => $state['counts']['lessons'], 'absences' => $state['counts']['absences'],
                'changes' => 0, 'message' => 'Delta-Synchronisation',
            ]);

            foreach (array_merge(array_diff(array_keys($previousAbsences), array_keys($currentAbsences)), array_diff(array_keys($currentAbsences), array_keys($previousAbsences)), array_keys(array_intersect_key($currentAbsences, $previousAbsences))) as $id) {
                $before = $previousAbsences[$id] ?? null;
                $after = $currentAbsences[$id] ?? null;
                $type = $before === null ? 'created' : ($after === null ? 'deleted' : 'updated');
                if ($type === 'updated' && $before === $after) continue;
                SyncChange::create(['sync_log_id' => $changeLog->id, 'entity_type' => 'absence', 'entity_id' => $id, 'change_type' => $type, 'before' => $before, 'after' => $after]);
                $changeCount++;
            }

            foreach (array_merge(array_diff(array_keys($previousLessons), array_keys($currentLessons)), array_diff(array_keys($currentLessons), array_keys($previousLessons)), array_keys(array_intersect_key($currentLessons, $previousLessons))) as $id) {
                $before = $previousLessons[$id] ?? null;
                $after = $currentLessons[$id] ?? null;
                $type = $before === null ? 'created' : ($after === null ? 'deleted' : 'updated');
                if ($type === 'updated' && $before === $after) continue;
                SyncChange::create(['sync_log_id' => $changeLog->id, 'entity_type' => 'lesson', 'entity_id' => $id, 'change_type' => $type, 'before' => $before, 'after' => $after]);
                $changeCount++;
            }

            $changeLog->update(['changes' => $changeCount]);
        } else {
            SyncLog::create([
                'direction' => 'mock_to_hub', 'source' => 'mock', 'status' => 'synced',
                'students' => $state['counts']['students'], 'classes' => $state['counts']['classes'],
                'lessons' => $state['counts']['lessons'], 'absences' => $state['counts']['absences'],
                'changes' => 0, 'message' => 'Initialer Synchronisationslauf: Basis-Snapshot erstellt',
            ]);
        }

        cache()->put('sync_hub_snapshot', ['absences' => $currentAbsences, 'lessons' => $currentLessons], now()->addDay());
        $state['changes'] = $changeCount;
        cache()->put('sync_hub_status', $state, now()->addHour());
        $state['changes'] = $changeCount;

        return ['status' => 'success', 'message' => 'Delta-Sync erfolgreich abgeschlossen', 'sync' => $state];
    }

    public function status(): array
    {
        return cache()->get('sync_hub_status', [
            'status' => 'idle',
            'last_sync' => null,
            'counts' => [],
            'source' => 'mock',
        ]);
    }

    public function logs(): array
    {
        return SyncLog::withCount('changes')->latest()->limit(100)->get()->toArray();
    }

    public function changes(): array
    {
        return SyncChange::with('log')->latest()->limit(200)->get()->toArray();
    }

    public function updateAbsence(Request $request, string $id): array
    {
        $before = collect($this->getMock('/api/absences'))->firstWhere('id', (int) $id);
        $input = $request->all();
        if (array_key_exists('status', $input)) {
            $input['status'] = $this->statusForMock($input['status']);
        }

        $response = Http::timeout(10)->put($this->mockUrl("/api/absences/$id"), $input);
        $response->throw();
        $after = $this->normalizeAbsenceRecord($response->json() ?? []);
        $before = is_array($before) ? $this->normalizeAbsenceRecord($before) : $before;
        $log = SyncLog::create(['direction' => 'hub_to_mock', 'source' => 'vue', 'status' => 'synced', 'changes' => 1, 'message' => 'Fehlzeit geändert']);
        SyncChange::create(['sync_log_id' => $log->id, 'entity_type' => 'absence', 'entity_id' => $id, 'change_type' => 'updated', 'before' => $before, 'after' => $after]);
        return $after;
    }

    public function deleteAbsence(string $id): array
    {
        $before = collect($this->getMock('/api/absences'))->firstWhere('id', (int) $id);
        $response = Http::timeout(10)->delete($this->mockUrl("/api/absences/$id"));
        $response->throw();
        $removed = $response->json() ?? $before;
        $log = SyncLog::create(['direction' => 'hub_to_mock', 'source' => 'vue', 'status' => 'synced', 'changes' => 1, 'message' => 'Fehlzeit gelöscht']);
        SyncChange::create(['sync_log_id' => $log->id, 'entity_type' => 'absence', 'entity_id' => $id, 'change_type' => 'deleted', 'before' => $before, 'after' => null]);
        return $removed;
    }

    public function updateLesson(Request $request, string $id): array
    {
        $before = collect($this->getMock('/api/timetable')['lessons'] ?? [])->firstWhere('id', $id);
        $response = Http::timeout(10)->put($this->mockUrl("/api/timetable/admin/lessons/$id"), $request->all());
        $response->throw();
        $after = $response->json() ?? [];
        $log = SyncLog::create(['direction' => 'hub_to_mock', 'source' => 'vue', 'status' => 'synced', 'changes' => 1, 'message' => 'Stunde geändert']);
        SyncChange::create(['sync_log_id' => $log->id, 'entity_type' => 'lesson', 'entity_id' => $id, 'change_type' => 'updated', 'before' => $before, 'after' => $after]);
        return $after;
    }

    public function deleteLesson(string $id): array
    {
        $before = collect($this->getMock('/api/timetable')['lessons'] ?? [])->firstWhere('id', $id);
        $response = Http::timeout(10)->delete($this->mockUrl("/api/timetable/admin/lessons/$id"));
        $response->throw();
        $removed = $response->json() ?? $before;
        $log = SyncLog::create(['direction' => 'hub_to_mock', 'source' => 'vue', 'status' => 'synced', 'changes' => 1, 'message' => 'Stunde gelöscht']);
        SyncChange::create(['sync_log_id' => $log->id, 'entity_type' => 'lesson', 'entity_id' => $id, 'change_type' => 'deleted', 'before' => $before, 'after' => null]);
        return $removed;
    }

    public function moodleAbsences(): array
    {
        if ($url = $this->moodleMockUrl()) {
            $response = Http::timeout(60)->get($url);
            $response->throw();

            return $response->json();
        }

        return MoodleAbsence::latest()->get()->map(function (MoodleAbsence $absence) {
            $record = $absence->toArray();
            $record['status'] = $this->normalizeAbsenceStatus($record['status'] ?? null);
            return $record;
        })->toArray();
    }

    public function createMoodleAbsence(Request $request): array|JsonResponse
    {
        if ($this->moodleMockUrl()) {
            return $this->proxyMoodleRequest('POST', data: $request->all());
        }

        $validated = $request->validate([
            'student_name' => ['required', 'string', 'max:150'],
            'class_name' => ['required', 'string', 'max:50'],
            'date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:64'],
        ]);

        $validated['status'] = $this->normalizeAbsenceStatus($validated['status'] ?? null);
        $absence = MoodleAbsence::create($validated);

        $log = SyncLog::create([
            'direction' => 'moodle_to_hub', 'source' => 'moodle', 'status' => 'synced',
            'changes' => 1, 'message' => 'Fehlzeit in Moodle erstellt',
        ]);
        SyncChange::create([
            'sync_log_id' => $log->id, 'entity_type' => 'moodle_absence',
            'entity_id' => (string) $absence->id, 'change_type' => 'created', 'after' => $absence->toArray(),
        ]);

        $record = $absence->toArray();
        $record['status'] = $this->normalizeAbsenceStatus($record['status'] ?? null);
        return $record;
    }

    public function updateMoodleAbsence(Request $request, string $id): array|JsonResponse
    {
        if ($this->moodleMockUrl()) {
            return $this->proxyMoodleRequest('PUT', $id, $request->all());
        }

        $absence = MoodleAbsence::findOrFail((int) $id);
        $before = $absence->toArray();

        $validated = $request->validate([
            'student_name' => ['required', 'string', 'max:150'],
            'class_name' => ['required', 'string', 'max:50'],
            'date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:64'],
        ]);
        $validated['status'] = $this->normalizeAbsenceStatus($validated['status'] ?? null);

        $absence->update($validated);

        $log = SyncLog::create([
            'direction' => 'moodle_to_hub', 'source' => 'moodle', 'status' => 'synced',
            'changes' => 1, 'message' => 'Fehlzeit in Moodle geändert',
        ]);
        SyncChange::create([
            'sync_log_id' => $log->id, 'entity_type' => 'moodle_absence',
            'entity_id' => (string) $absence->id, 'change_type' => 'updated',
            'before' => $before, 'after' => $absence->toArray(),
        ]);

        $record = $absence->toArray();
        $record['status'] = $this->normalizeAbsenceStatus($record['status'] ?? null);
        return $record;
    }

    public function deleteMoodleAbsence(string $id): array|JsonResponse
    {
        if ($this->moodleMockUrl()) {
            return $this->proxyMoodleRequest('DELETE', $id);
        }

        $absence = MoodleAbsence::findOrFail((int) $id);
        $before = $absence->toArray();
        $absence->delete();

        $log = SyncLog::create([
            'direction' => 'moodle_to_hub', 'source' => 'moodle', 'status' => 'synced',
            'changes' => 1, 'message' => 'Fehlzeit in Moodle gelöscht',
        ]);
        SyncChange::create([
            'sync_log_id' => $log->id, 'entity_type' => 'moodle_absence',
            'entity_id' => $id, 'change_type' => 'deleted', 'before' => $before, 'after' => null,
        ]);

        return $before;
    }

    public function systemComparison(): array
    {
        $webuntisAbsences = collect($this->getMock('/api/absences'));
        $moodleAbsences = collect($this->moodleAbsences());

        $webuntisByName = $webuntisAbsences->keyBy(fn ($item) => strtolower($item['studentName'] ?? '') . '|' . ($item['date'] ?? ''));
        $moodleByName = $moodleAbsences->reverse()->keyBy(fn ($item) => strtolower($item['student_name']) . '|' . $item['date']);

        $onlyInWebUntis = $webuntisAbsences->filter(fn ($item) => !$moodleByName->has(strtolower($item['studentName'] ?? '') . '|' . ($item['date'] ?? '')))->values();
        $onlyInMoodle = $moodleAbsences->filter(fn ($item) => !$webuntisByName->has(strtolower($item['student_name']) . '|' . $item['date']))->values();

        $statusDifferences = collect();
        $matchingRecords = collect();

        foreach ($webuntisByName as $key => $webuntisAbsence) {
            if (!$moodleByName->has($key)) {
                continue;
            }

            $moodleAbsence = $moodleByName->get($key);
            $webuntisStatus = $this->normalizeAbsenceStatus((string) ($webuntisAbsence['status'] ?? null));
            $moodleStatus = $this->normalizeAbsenceStatus($moodleAbsence['status'] ?? null);

            $record = [
                'key' => $key,
                'student_name' => $webuntisAbsence['studentName'] ?? $moodleAbsence['student_name'],
                'class_name' => $webuntisAbsence['className'] ?? $moodleAbsence['class_name'],
                'date' => $webuntisAbsence['date'] ?? $moodleAbsence['date'],
                'webuntis_status' => $webuntisStatus,
                'moodle_status' => $moodleStatus,
            ];

            if ($webuntisStatus === $moodleStatus) {
                $matchingRecords->push($record);
            } else {
                $statusDifferences->push($record);
            }
        }

        return [
            'only_in_webuntis' => $onlyInWebUntis,
            'only_in_moodle' => $onlyInMoodle,
            'status_differences' => $statusDifferences->values(),
            'matching_records' => $matchingRecords->values(),
            'webuntis_count' => $webuntisAbsences->count(),
            'moodle_count' => $moodleAbsences->count(),
            'matching_count' => $matchingRecords->count(),
            'status_difference_count' => $statusDifferences->count(),
        ];
    }

    public function seating(string $className): array
    {
        $response = Http::timeout(10)->get($this->mockUrl('/api/seating/' . urlencode($className)));
        $response->throw();
        return $response->json() ?? [];
    }

    public function updateSeating(Request $request, string $className): array
    {
        $validated = $request->validate(['seats' => ['required', 'array']]);
        $response = Http::timeout(10)->put($this->mockUrl('/api/seating/' . urlencode($className)), $validated);
        $response->throw();
        return $response->json() ?? [];
    }

    public function updateStudentPhoto(Request $request, string $id): array
    {
        $validated = $request->validate(['photoUrl' => ['nullable', 'string', 'max:1000000']]);
        $response = Http::timeout(10)->put($this->mockUrl('/api/students/' . urlencode($id) . '/photo'), $validated);
        $response->throw();
        return $response->json() ?? [];
    }
}
