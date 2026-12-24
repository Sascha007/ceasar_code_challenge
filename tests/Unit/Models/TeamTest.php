<?php

namespace Tests\Unit\Models;

use App\Models\Competition;
use App\Models\Puzzle;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    public function test_team_belongs_to_competition(): void
    {
        $competition = Competition::factory()->create();
        $team = Team::factory()->create(['competition_id' => $competition->id]);

        $this->assertInstanceOf(Competition::class, $team->competition);
        $this->assertEquals($competition->id, $team->competition->id);
    }

    public function test_team_has_puzzle(): void
    {
        $team = Team::factory()->create();
        $puzzle = Puzzle::factory()->create(['team_id' => $team->id]);

        $this->assertInstanceOf(Puzzle::class, $team->puzzle);
        $this->assertEquals($puzzle->id, $team->puzzle->id);
    }

    public function test_team_has_many_submissions(): void
    {
        $team = Team::factory()->create();
        $team->submissions()->create([
            'content' => 'Test submission',
            'is_correct' => false,
        ]);

        $this->assertCount(1, $team->submissions);
    }

    public function test_is_ready_returns_false_when_ready_at_is_null(): void
    {
        $team = Team::factory()->create(['ready_at' => null]);

        $this->assertFalse($team->isReady());
    }

    public function test_is_ready_returns_true_when_ready_at_is_set(): void
    {
        $team = Team::factory()->create(['ready_at' => now()]);

        $this->assertTrue($team->isReady());
    }

    public function test_mark_ready_sets_ready_at_timestamp(): void
    {
        $competition = Competition::factory()->ready()->create();
        $team = Team::factory()->create([
            'competition_id' => $competition->id,
            'ready_at' => null,
        ]);

        $result = $team->markReady();

        $this->assertTrue($result);
        $this->assertNotNull($team->refresh()->ready_at);
    }

    public function test_mark_ready_returns_false_if_already_ready(): void
    {
        $competition = Competition::factory()->ready()->create();
        $team = Team::factory()->create([
            'competition_id' => $competition->id,
            'ready_at' => now(),
        ]);

        $result = $team->markReady();

        $this->assertFalse($result);
    }

    public function test_mark_ready_returns_false_if_competition_not_ready(): void
    {
        $competition = Competition::factory()->create(['status' => Competition::STATUS_DRAFT]);
        $team = Team::factory()->create([
            'competition_id' => $competition->id,
            'ready_at' => null,
        ]);

        $result = $team->markReady();

        $this->assertFalse($result);
    }

    public function test_is_solved_returns_false_when_solved_at_is_null(): void
    {
        $team = Team::factory()->create(['solved_at' => null]);

        $this->assertFalse($team->isSolved());
    }

    public function test_is_solved_returns_true_when_solved_at_is_set(): void
    {
        $team = Team::factory()->create(['solved_at' => now()]);

        $this->assertTrue($team->isSolved());
    }

    public function test_mark_solved_sets_solved_at_timestamp(): void
    {
        $team = Team::factory()->create(['solved_at' => null]);

        $result = $team->markSolved();

        $this->assertTrue($result);
        $this->assertNotNull($team->refresh()->solved_at);
    }

    public function test_mark_solved_returns_false_if_already_solved(): void
    {
        $team = Team::factory()->create(['solved_at' => now()]);

        $result = $team->markSolved();

        $this->assertFalse($result);
    }

    public function test_record_attempt_increments_attempts_count(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create([
            'competition_id' => $competition->id,
            'attempts' => 0,
        ]);
        $puzzle = Puzzle::factory()->create([
            'team_id' => $team->id,
            'competition_id' => $competition->id,
            'plaintext' => 'Hello World',
        ]);

        $team->recordAttempt('Wrong Answer');

        $this->assertEquals(1, $team->refresh()->attempts);
    }

    public function test_record_attempt_creates_submission(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create(['competition_id' => $competition->id]);
        $puzzle = Puzzle::factory()->create([
            'team_id' => $team->id,
            'competition_id' => $competition->id,
            'plaintext' => 'Hello World',
        ]);

        $team->recordAttempt('Test Answer');

        $this->assertCount(1, $team->submissions);
        $this->assertEquals('Test Answer', $team->submissions->first()->content);
    }

    public function test_record_attempt_marks_team_as_solved_on_correct_answer(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create([
            'competition_id' => $competition->id,
            'solved_at' => null,
        ]);
        $puzzle = Puzzle::factory()->create([
            'team_id' => $team->id,
            'competition_id' => $competition->id,
            'plaintext' => 'Hello World',
        ]);

        $team->recordAttempt('Hello World');

        $this->assertNotNull($team->refresh()->solved_at);
    }

    public function test_record_attempt_returns_false_if_competition_not_running(): void
    {
        $competition = Competition::factory()->create(['status' => Competition::STATUS_READY]);
        $team = Team::factory()->create(['competition_id' => $competition->id]);
        $puzzle = Puzzle::factory()->create([
            'team_id' => $team->id,
            'competition_id' => $competition->id,
        ]);

        $result = $team->recordAttempt('Test Answer');

        $this->assertFalse($result);
    }

    public function test_record_attempt_returns_false_if_already_solved(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create([
            'competition_id' => $competition->id,
            'solved_at' => now(),
        ]);
        $puzzle = Puzzle::factory()->create([
            'team_id' => $team->id,
            'competition_id' => $competition->id,
        ]);

        $result = $team->recordAttempt('Test Answer');

        $this->assertFalse($result);
    }

    public function test_team_rate_limiting_allows_submissions_within_limit(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create(['competition_id' => $competition->id]);
        $puzzle = Puzzle::factory()->forTeam($team)->create();

        // Create 3 submissions (less than default limit of 5)
        for ($i = 0; $i < 3; $i++) {
            $team->submissions()->create([
                'puzzle_id' => $puzzle->id,
                'content' => "Attempt $i",
                'is_correct' => false,
            ]);
        }

        $this->assertFalse($team->isRateLimited());
    }

    public function test_team_rate_limiting_blocks_excessive_submissions(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create(['competition_id' => $competition->id]);
        $puzzle = Puzzle::factory()->forTeam($team)->create();

        // Create 5 submissions (equal to default limit)
        for ($i = 0; $i < 5; $i++) {
            $team->submissions()->create([
                'puzzle_id' => $puzzle->id,
                'content' => "Attempt $i",
                'is_correct' => false,
            ]);
        }

        $this->assertTrue($team->isRateLimited());
    }

    public function test_team_rate_limiting_respects_time_decay(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create(['competition_id' => $competition->id]);
        $puzzle = Puzzle::factory()->forTeam($team)->create();

        // Create 5 old submissions (more than 2 minutes ago)
        for ($i = 0; $i < 5; $i++) {
            $submission = $team->submissions()->create([
                'puzzle_id' => $puzzle->id,
                'content' => "Old Attempt $i",
                'is_correct' => false,
            ]);
            $submission->created_at = now()->subMinutes(3);
            $submission->save();
        }

        // Should not be rate limited as submissions are old
        $this->assertFalse($team->isRateLimited());
    }

    public function test_team_record_attempt_prevents_submissions_when_rate_limited(): void
    {
        $competition = Competition::factory()->running()->create();
        $team = Team::factory()->create(['competition_id' => $competition->id]);
        $puzzle = Puzzle::factory()->forTeam($team)->create();

        // Fill up the rate limit
        for ($i = 0; $i < 5; $i++) {
            $team->submissions()->create([
                'puzzle_id' => $puzzle->id,
                'content' => "Attempt $i",
                'is_correct' => false,
            ]);
        }

        // Try to record another attempt
        $result = $team->recordAttempt('Another attempt');

        $this->assertFalse($result);
    }
}
