<?php

namespace Tests\Feature;

use App\Models\MoodleAbsence;
use Database\Seeders\DemoAbsenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AbsenceComparisonTest extends TestCase
{
    use RefreshDatabase;

    private function webuntisAbsence(): array
    {
        return [
            'id' => 1,
            'studentName' => 'Mira Fischer',
            'className' => 'FIA25A',
            'date' => '2026-10-12',
            'reason' => 'Krankheit',
            'status' => 'EXCUSED',
        ];
    }

    private function moodleAbsence(string $status = 'ABGEMELDET_MIT_ATTEST'): array
    {
        return [
            'student_name' => 'Mira Fischer',
            'class_name' => 'FIA25A',
            'date' => '2026-10-12',
            'reason' => 'Krankheit',
            'status' => $status,
        ];
    }

    public function test_comparison_uses_the_moodle_service_instead_of_local_data(): void
    {
        config(['services.moodle_mock.url' => 'http://moodle']);
        MoodleAbsence::create($this->moodleAbsence('NACHFRAGEBEDARF'));
        Http::fake([
            '*/api/absences' => Http::response([$this->webuntisAbsence()]),
            'moodle/api/sync-hub/moodle/absences' => Http::response([$this->moodleAbsence()]),
        ]);

        $this->getJson('/api/sync-hub/comparison')
            ->assertOk()
            ->assertJsonCount(0, 'only_in_webuntis')
            ->assertJsonCount(0, 'only_in_moodle')
            ->assertJsonCount(0, 'status_differences')
            ->assertJsonPath('matching_count', 1);
    }

    public function test_local_comparison_detects_real_status_and_date_differences(): void
    {
        config(['services.moodle_mock.url' => null]);
        $absence = MoodleAbsence::create($this->moodleAbsence('NACHFRAGEBEDARF'));
        Http::fake(['*/api/absences' => Http::response([$this->webuntisAbsence()])]);

        $this->getJson('/api/sync-hub/comparison')
            ->assertOk()
            ->assertJsonPath('status_difference_count', 1);

        $absence->update(['status' => 'ABGEMELDET_MIT_ATTEST']);
        $this->getJson('/api/sync-hub/comparison')
            ->assertOk()
            ->assertJsonPath('matching_count', 1);

        $absence->update(['date' => '2026-10-13']);
        $this->getJson('/api/sync-hub/comparison')
            ->assertOk()
            ->assertJsonCount(1, 'only_in_webuntis')
            ->assertJsonCount(1, 'only_in_moodle');
    }

    public function test_comparison_does_not_fall_back_to_stale_local_data_when_moodle_is_unavailable(): void
    {
        config(['services.moodle_mock.url' => 'http://moodle']);
        MoodleAbsence::create($this->moodleAbsence());
        Http::fake([
            '*/api/absences' => Http::response([$this->webuntisAbsence()]),
            'moodle/api/sync-hub/moodle/absences' => Http::response(['message' => 'Unavailable'], 503),
        ]);

        $this->getJson('/api/sync-hub/comparison')->assertStatus(500);
    }

    public function test_moodle_changes_are_forwarded_and_errors_are_preserved(): void
    {
        config(['services.moodle_mock.url' => 'http://moodle']);
        Http::fake(['moodle/api/sync-hub/moodle/absences*' => Http::response(['message' => 'Invalid data'], 422)]);

        $this->postJson('/api/sync-hub/moodle/absences', $this->moodleAbsence())
            ->assertStatus(422)
            ->assertJsonPath('message', 'Invalid data');
        $this->putJson('/api/sync-hub/moodle/absences/42', $this->moodleAbsence())->assertStatus(422);
        $this->deleteJson('/api/sync-hub/moodle/absences/42')->assertStatus(422);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'http://moodle/api/sync-hub/moodle/absences'
            && $request['date'] === '2026-10-12');
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'http://moodle/api/sync-hub/moodle/absences/42');
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'http://moodle/api/sync-hub/moodle/absences/42');
        $this->assertDatabaseCount('moodle_absences', 0);
    }

    public function test_demo_seeder_preserves_existing_moodle_data(): void
    {
        MoodleAbsence::create($this->moodleAbsence());

        $this->seed(DemoAbsenceSeeder::class);

        $this->assertDatabaseCount('moodle_absences', 1);
        $this->assertDatabaseHas('moodle_absences', $this->moodleAbsence());
    }
}
