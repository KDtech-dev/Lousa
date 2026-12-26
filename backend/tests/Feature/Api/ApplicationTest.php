<?php

namespace Tests\Feature\Api;

use App\Enums\AssessmentStatus;
use App\Enums\AttemptStatus;
use App\Models\Assessment;
use App\Models\AssessmentApplication;
use App\Models\Attempt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ApplicationTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private Assessment $assessment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 11:00:00');
        $this->teacher = User::factory()->teacher()->create();
        $this->assessment = $this->assessmentFor($this->teacher);
    }

    public function test_teacher_publishes_lists_shows_and_closes(): void
    {
        $created = $this->publish(['attemptMode' => 'multiple'])
            ->assertCreated()
            ->assertJsonPath('data.assessmentId', (string) $this->assessment->id)
            ->assertJsonPath('data.accessMode', 'name')
            ->assertJsonPath('data.allowedEmails', [])
            ->assertJsonPath('data.appRequired', false)
            ->assertJsonPath('data.attemptMode', 'multiple')
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.startAt', '2027-03-10T11:00:00.000000Z')
            ->assertJsonPath('data.snapshot.questions.0.correctAnswer', 'A');
        $id = $created->json('data.id');
        $this->assertIsString($id);
        $this->assertMatchesRegularExpression('/^[A-HJKMNP-Z2-9]{8}$/', $created->json('data.code'));

        $second = $this->publish()->assertCreated()->assertJsonPath('data.attemptMode', 'single')->json('data.id');

        $this->asTeacher()->getJson('/api/applications')->assertOk()
            ->assertJsonPath('data.*.id', [$second, $id]);
        $this->getJson("/api/applications/{$id}")->assertOk()->assertJsonPath('data.id', $id);

        $this->patchJson("/api/applications/{$id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $closedAt = AssessmentApplication::findOrFail($id)->closed_at;
        $this->travel(5)->minutes();
        $this->patchJson("/api/applications/{$id}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertEquals($closedAt, AssessmentApplication::findOrFail($id)->closed_at);

        $this->getJson('/api/applications?status=closed')->assertJsonPath('data.*.id', [$id]);
        $this->getJson("/api/applications?assessmentId={$this->assessment->id}")->assertJsonCount(2, 'data');
        $this->getJson('/api/applications?assessmentId=999')->assertJsonCount(0, 'data');
        $this->getJson('/api/applications?status=other')->assertUnprocessable();
    }

    public function test_editing_or_archiving_the_activity_does_not_change_the_published_copy(): void
    {
        $id = $this->publish()->json('data.id');
        $before = $this->getJson("/api/applications/{$id}")->json('data.snapshot');

        $this->putJson("/api/activities/{$this->assessment->id}", [
            'title' => 'Changed',
            'subject' => 'Changed',
            'questions' => [[
                'type' => 'open', 'prompt' => 'New', 'options' => [], 'correctAnswer' => null, 'points' => 5,
            ]],
        ])->assertOk();
        $this->patchJson("/api/activities/{$this->assessment->id}/archive")->assertOk();

        $this->assertSame($before, $this->getJson("/api/applications/{$id}")->json('data.snapshot'));
        $this->publish()->assertConflict()->assertJsonPath('code', 'ASSESSMENT_ARCHIVED');
    }

    public function test_a_teacher_cannot_reach_another_teachers_records(): void
    {
        $id = $this->publish()->json('data.id');
        // Sanctum's guard keeps the first user it resolved, which only matters inside one test process.
        $this->app['auth']->forgetGuards();
        $this->actingAs(User::factory()->teacher()->create(), 'web');

        $this->getJson('/api/applications')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/applications/{$id}")->assertNotFound()->assertJsonPath('code', 'APP_NOT_FOUND');
        $this->patchJson("/api/applications/{$id}/close")->assertNotFound();
        $this->postJson('/api/applications', $this->payload())
            ->assertNotFound()->assertJsonPath('code', 'ASSESSMENT_NOT_FOUND');
        $this->assertDatabaseHas('assessment_applications', ['id' => $id, 'status' => 'published']);
    }

    public function test_only_teachers_can_manage_applications(): void
    {
        $this->postJson('/api/applications', $this->payload())
            ->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->actingAs(User::factory()->student()->create(), 'web');
        $this->getJson('/api/applications')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
        $this->getJson('/api/applications/1')->assertForbidden();
        $this->postJson('/api/applications', $this->payload())->assertForbidden()
            ->assertJsonPath('message', 'Somente professores podem gerenciar aplicações.');
    }

    #[DataProvider('invalidPayloads')]
    public function test_invalid_publication_is_rejected(array $changes, string $field): void
    {
        $this->publish($changes)->assertUnprocessable()
            ->assertJsonValidationErrors($field)->assertJsonPath('code', 'VALIDATION_FAILED');
        $this->assertDatabaseCount('assessment_applications', 0);
    }

    public static function invalidPayloads(): array
    {
        return [
            'end before start' => [['endAt' => '2027-03-10T10:00:00Z'], 'endAt'],
            'end in the past' => [['startAt' => '2027-03-09T10:00:00Z', 'endAt' => '2027-03-09T11:00:00Z'], 'endAt'],
            'no offset' => [['startAt' => '2027-03-10T11:00:00'], 'startAt'],
            'not a date' => [['startAt' => ['x']], 'startAt'],
            'zero duration' => [['durationMinutes' => 0], 'durationMinutes'],
            'long duration' => [['durationMinutes' => 1441], 'durationMinutes'],
            'e-mail access' => [['accessMode' => 'email'], 'accessMode'],
            'e-mail list' => [['allowedEmails' => ['a@example.test']], 'allowedEmails'],
            'app required' => [['appRequired' => true], 'appRequired'],
            'attempt mode' => [['attemptMode' => 'three'], 'attemptMode'],
            'activity id' => [['assessmentId' => 'abc'], 'assessmentId'],
        ];
    }

    public function test_browser_dates_and_offsets_are_stored_in_utc(): void
    {
        $this->publish(['startAt' => '2027-03-10T08:00:00-03:00', 'endAt' => '2027-03-10T12:40:00.000Z'])
            ->assertCreated()
            ->assertJsonPath('data.startAt', '2027-03-10T11:00:00.000000Z')
            ->assertJsonPath('data.endAt', '2027-03-10T12:40:00.000000Z');
    }

    public function test_an_activity_without_questions_cannot_be_published(): void
    {
        $empty = Assessment::factory()->create(['teacher_id' => $this->teacher->id]);

        $this->publish(['assessmentId' => (string) $empty->id])->assertJsonValidationErrors('assessmentId');
    }

    public function test_public_page_hides_questions_and_accepts_a_loosely_typed_code(): void
    {
        $code = $this->publish()->json('data.code');
        $typed = strtolower(substr($code, 0, 4).' '.substr($code, 4));

        $response = $this->getJson('/api/public/applications/'.rawurlencode($typed))->assertOk()
            ->assertJsonPath('data.code', $code)
            ->assertJsonPath('data.questionCount', 2)
            ->assertJsonPath('data.totalPoints', 3.5)
            ->assertJsonPath('data.state', 'open');
        $this->assertStringNotContainsString('Which option', $response->content());
        $this->assertStringNotContainsString('correctAnswer', $response->content());

        $this->getJson('/api/public/applications/ZZZZZZZZ')
            ->assertNotFound()->assertJsonPath('code', 'APP_NOT_FOUND');
    }

    public function test_student_starts_with_a_name_and_never_receives_the_answer_key(): void
    {
        $code = $this->publish()->json('data.code');

        $response = $this->start($code, '  Ana Souza ')->assertCreated()
            ->assertJsonPath('data.attempt.name', 'Ana Souza')
            ->assertJsonPath('data.attempt.deadlineAt', '2027-03-10T11:50:00.000000Z')
            ->assertJsonPath('data.questions.0.options', ['A', 'B'])
            ->assertJsonCount(2, 'data.questions');
        $this->assertStringNotContainsString('correctAnswer', $response->content());
        $this->assertDatabaseMissing('attempts', ['token_hash' => $response->json('data.token')]);

        $this->start($code, '')->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->start($code, str_repeat('a', 121))->assertUnprocessable();
    }

    public function test_deadline_never_passes_the_end_of_the_application(): void
    {
        $code = $this->publish()->json('data.code');
        $this->travelTo('2027-03-10 12:30:00');

        $this->start($code, 'Ana')->assertJsonPath('data.attempt.deadlineAt', '2027-03-10T12:40:00.000000Z');
    }

    public function test_students_cannot_start_outside_the_window_or_after_closing(): void
    {
        $response = $this->publish(['startAt' => '2027-03-10T11:30:00Z']);
        $code = $response->json('data.code');
        $this->start($code, 'Ana')->assertConflict()->assertJsonPath('code', 'APP_NOT_OPEN');

        $this->travelTo('2027-03-10 12:40:00');
        $this->start($code, 'Ana')->assertConflict()->assertJsonPath('code', 'APP_CLOSED');

        $this->travelTo('2027-03-10 12:00:00');
        $this->start($code, 'Ana')->assertCreated();
        $this->asTeacher()->patchJson("/api/applications/{$response->json('data.id')}/close")->assertOk();
        $this->start($code, 'Bia')->assertConflict()->assertJsonPath('code', 'APP_CLOSED');
    }

    public function test_repeated_names_are_separate_attempts(): void
    {
        $code = $this->publish()->json('data.code');
        $first = $this->start($code, 'Ana Souza')->assertCreated();
        $second = $this->start($code, 'Ana Souza')->assertCreated();

        $this->assertNotSame($first->json('data.attempt.id'), $second->json('data.attempt.id'));
        $this->assertNotSame($first->json('data.token'), $second->json('data.token'));
    }

    public function test_an_open_attempt_continues_with_its_original_name_and_deadline(): void
    {
        $code = $this->publish()->json('data.code');
        $first = $this->start($code, 'Ana')->json('data');
        $this->travel(10)->minutes();

        $this->start($code, 'Outra', $first['token'])->assertOk()
            ->assertJsonPath('data.attempt', $first['attempt'])
            ->assertJsonPath('data.token', $first['token']);
        $this->assertDatabaseCount('attempts', 1);
    }

    public function test_single_mode_blocks_the_same_browser_and_multiple_mode_does_not(): void
    {
        foreach (['single' => 409, 'multiple' => 201] as $mode => $status) {
            $this->travelTo('2027-03-10 11:00:00');
            $code = $this->publish(['attemptMode' => $mode])->json('data.code');
            $first = $this->start($code, 'Ana')->json('data');
            $this->travelTo('2027-03-10 11:50:00');

            $response = $this->start($code, 'Ana', $first['token'])->assertStatus($status);
            if ($mode === 'single') {
                $response->assertJsonPath('code', 'ATTEMPT_LIMIT');
            } else {
                $this->assertDatabaseHas('attempts', ['id' => $first['attempt']['id'], 'status' => 'expired']);
            }
        }
    }

    public function test_a_token_from_another_application_has_no_effect(): void
    {
        $token = $this->start($this->publish()->json('data.code'), 'Ana')->json('data.token');

        $this->start($this->publish()->json('data.code'), 'Ana', $token)->assertCreated();
    }

    public function test_closing_finishes_open_attempts_without_extending_their_deadline(): void
    {
        $response = $this->publish(['durationMinutes' => 10]);
        $early = $this->start($response->json('data.code'), 'Ana')->json('data.attempt.id');
        $this->travel(9)->minutes();
        $late = $this->start($response->json('data.code'), 'Bia')->json('data.attempt.id');
        $this->travel(5)->minutes();
        $this->asTeacher()->patchJson("/api/applications/{$response->json('data.id')}/close")->assertOk();

        $this->assertSame(AttemptStatus::Expired, Attempt::findOrFail($early)->status);
        $this->assertSame('11:10:00', Attempt::findOrFail($early)->ended_at->format('H:i:s'));
        $this->assertSame('11:14:00', Attempt::findOrFail($late)->ended_at->format('H:i:s'));
    }

    public function test_a_class_sharing_one_ip_can_start_in_the_same_minute(): void
    {
        $code = $this->publish()->json('data.code');

        foreach (range(1, 40) as $number) {
            $this->getJson("/api/public/applications/{$code}")->assertOk();
            $this->start($code, "Aluno {$number}")->assertCreated();
        }
    }

    public function test_student_data_is_deleted_one_year_after_the_application_ends(): void
    {
        $code = $this->publish()->json('data.code');
        $this->start($code, 'Ana')->assertCreated();

        $this->travelTo('2028-03-10 12:39:00');
        $this->artisan('model:prune', ['--model' => [Attempt::class]])->assertSuccessful();
        $this->assertDatabaseCount('attempts', 1);

        $this->travelTo('2028-03-10 12:40:00');
        $this->artisan('model:prune', ['--model' => [Attempt::class]])->assertSuccessful();
        $this->assertDatabaseCount('attempts', 0);
        $this->assertDatabaseCount('assessment_applications', 1);
    }

    private function asTeacher(): self
    {
        return $this->actingAs($this->teacher, 'web');
    }

    private function publish(array $changes = [])
    {
        return $this->asTeacher()->postJson('/api/applications', $changes + $this->payload());
    }

    private function start(string $code, string $name, ?string $token = null)
    {
        return $this->postJson(
            "/api/public/applications/{$code}/attempts",
            ['name' => $name],
            $token ? ['Authorization' => "Bearer {$token}"] : [],
        );
    }

    private function payload(): array
    {
        return [
            'assessmentId' => (string) $this->assessment->id,
            'accessMode' => 'name',
            'allowedEmails' => [],
            'appRequired' => false,
            'startAt' => '2027-03-10T11:00:00Z',
            'endAt' => '2027-03-10T12:40:00Z',
            'durationMinutes' => 50,
        ];
    }

    private function assessmentFor(User $teacher): Assessment
    {
        $assessment = Assessment::factory()->create([
            'teacher_id' => $teacher->id,
            'status' => AssessmentStatus::Draft,
        ]);
        $assessment->questions()->createMany([
            [
                'position' => 1, 'type' => 'single', 'prompt' => 'Which option is correct?',
                'options' => ['A', 'B'], 'correct_answer' => 'A', 'points' => 2,
            ],
            [
                'position' => 2, 'type' => 'open', 'prompt' => 'Explain.',
                'options' => [], 'correct_answer' => null, 'points' => 1.5,
            ],
        ]);

        return $assessment;
    }
}
