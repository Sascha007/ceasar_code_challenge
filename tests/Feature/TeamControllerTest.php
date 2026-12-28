<?php

namespace Tests\Feature;

use App\Models\Competition;
use App\Models\Puzzle;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamControllerTest extends TestCase
{
    use RefreshDatabase;

    private function createTeamWithPuzzle(string $status): Team
    {
        $competition = Competition::factory()->create([
            'status' => $status,
            'started_at' => $status === Competition::STATUS_RUNNING ? now() : null,
        ]);

        $team = Team::factory()->create(['competition_id' => $competition->id]);

        Puzzle::create([
            'competition_id' => $competition->id,
            'team_id' => $team->id,
            'plaintext' => 'Geheime Loesung',
            'shift' => 3,
        ]);

        return $team;
    }

    public function test_show_page_does_not_leak_plaintext(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_RUNNING);

        $this->get(route('team.show', $team))
            ->assertOk()
            ->assertSee($team->puzzle->ciphertext)
            ->assertDontSee('Geheime Loesung');
    }

    public function test_show_page_renders_without_puzzle(): void
    {
        $team = Team::factory()->create();

        $this->get(route('team.show', $team))->assertOk();
    }

    public function test_team_can_be_marked_ready(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_READY);

        $this->postJson(route('team.ready', $team))
            ->assertOk()
            ->assertJson(['status' => 'success']);

        $this->assertNotNull($team->fresh()->ready_at);
    }

    public function test_ready_fails_when_competition_not_ready(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_DRAFT);

        $this->postJson(route('team.ready', $team))
            ->assertOk()
            ->assertJson(['status' => 'error']);

        $this->assertNull($team->fresh()->ready_at);
    }

    public function test_correct_solution_solves_puzzle(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_RUNNING);

        $this->postJson(route('team.submit', $team), ['solution' => 'geheime loesung'])
            ->assertOk()
            ->assertJson(['status' => 'success', 'attempts' => 1]);

        $this->assertTrue($team->fresh()->isSolved());
    }

    public function test_wrong_solution_is_rejected(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_RUNNING);

        $this->postJson(route('team.submit', $team), ['solution' => 'falsch'])
            ->assertOk()
            ->assertJson(['status' => 'error', 'attempts' => 1]);

        $this->assertFalse($team->fresh()->isSolved());
    }

    public function test_submit_fails_when_competition_not_running(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_READY);

        $this->postJson(route('team.submit', $team), ['solution' => 'Geheime Loesung'])
            ->assertOk()
            ->assertJson(['status' => 'error', 'attempts' => 0]);
    }

    public function test_submit_requires_solution(): void
    {
        $team = $this->createTeamWithPuzzle(Competition::STATUS_RUNNING);

        $this->postJson(route('team.submit', $team), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('solution');
    }
}
