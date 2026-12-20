<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Soranoiseki\BookGroup\Models\Election\Namelist;
use Soranoiseki\BookGroup\Models\Election\Result;
use Tests\TestCase;

/**
 * Vote counter. Runs against the in-memory SQLite database configured in phpunit.xml.
 */
class ElectionTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $roles = ['election']): User
    {
        $user = User::factory()->create(['firstname' => 'Test', 'lastname' => 'User', 'enabled' => true]);
        foreach ($roles as $name) {
            $role = Role::firstOrCreate(['internal_name' => $name], ['name' => $name]);
            $user->roles()->attach($role->id);
        }

        return $user;
    }

    private function namelist(): Namelist
    {
        return Namelist::create(['title' => 'Testwahl', 'candidates' => [
            ['code' => 'AA', 'name' => '甲一'],
            ['code' => 'BB', 'name' => '乙二'],
            ['code' => 'CC', 'name' => '丙三'],
        ]]);
    }

    public function test_page_and_api_need_the_election_role(): void
    {
        $this->actingAs($this->user([]))->get('/election')->assertUnauthorized();
        $this->actingAs($this->user([]))->getJson('/api/election/summary')->assertUnauthorized();
        $this->actingAs($this->user(['election_namelist']))->getJson('/api/election/summary')->assertUnauthorized();

        $this->actingAs($this->user())->get('/election')->assertOk()->assertSee('app-election', false);
        $this->actingAs($this->user())->getJson('/api/election/summary')
            ->assertOk()->assertJsonPath('canEditNamelists', false);
        $this->actingAs($this->user(['election', 'election_namelist']))->getJson('/api/election/summary')
            ->assertJsonPath('canEditNamelists', true);
    }

    public function test_changing_name_lists_needs_the_namelist_role(): void
    {
        $list = $this->namelist();
        $payload = ['title' => 'Neu', 'validUntil' => now('Europe/Berlin')->addDays(5)->toDateString(), 'candidates' => [['code' => 'xx', 'name' => '某人']]];

        $counter = $this->user();
        $this->actingAs($counter)->postJson('/api/election/namelists', $payload)->assertForbidden();
        $this->actingAs($counter)->putJson("/api/election/namelists/{$list->id}", $payload)->assertForbidden();
        $this->actingAs($counter)->deleteJson("/api/election/namelists/{$list->id}")->assertForbidden();

        // Admins may change name lists without the extra role.
        $admin = $this->user(['election', 'admin']);
        $this->actingAs($admin)->getJson('/api/election/summary')->assertJsonPath('canEditNamelists', true);
        $this->actingAs($admin)->postJson('/api/election/namelists', $payload)->assertOk();

        $editor = $this->user(['election', 'election_namelist']);
        $this->actingAs($editor)->postJson('/api/election/namelists', $payload)
            ->assertOk()->assertJsonPath('namelist.candidates.0.code', 'XX');
        $this->actingAs($editor)->putJson("/api/election/namelists/{$list->id}", $payload)->assertOk();
        $this->assertSame('某人', $list->fresh()->candidates[0]['name']);
    }

    public function test_name_list_codes_must_be_unique(): void
    {
        $editor = $this->user(['election', 'election_namelist']);

        $this->actingAs($editor)->postJson('/api/election/namelists', ['title' => 'X', 'validUntil' => now('Europe/Berlin')->toDateString(), 'candidates' => [
            ['code' => 'AB', 'name' => '甲'],
            ['code' => 'ab', 'name' => '乙'],
        ]])->assertStatus(422)->assertJsonValidationErrors('candidates');
    }

    public function test_expired_name_lists_are_locked_but_still_listed(): void
    {
        $list = $this->namelist();
        $editor = $this->user(['election', 'election_namelist']);
        $today = now('Europe/Berlin')->toDateString();
        $payload = ['title' => 'Neu', 'validUntil' => $today, 'candidates' => [['code' => 'XX', 'name' => '某人']]];

        // Valid up to and including the last day.
        $list->update(['valid_until' => $today]);
        $this->actingAs($editor)->putJson("/api/election/namelists/{$list->id}", $payload)->assertOk();

        $list->update(['valid_until' => now('Europe/Berlin')->subDay()->toDateString()]);
        $this->actingAs($editor)->putJson("/api/election/namelists/{$list->id}", $payload)->assertStatus(423);
        $this->actingAs($editor)->deleteJson("/api/election/namelists/{$list->id}")->assertStatus(423);
        $this->assertSame('某人', $list->fresh()->candidates[0]['name']);

        $this->actingAs($editor)->getJson('/api/election/summary')
            ->assertJsonPath('namelists.0.expired', true)->assertJsonPath('namelists.0.validUntil', $list->fresh()->valid_until->toDateString());
    }

    public function test_validity_must_be_set_and_not_in_the_past(): void
    {
        $editor = $this->user(['election', 'election_namelist']);
        $base = ['title' => 'X', 'candidates' => [['code' => 'A', 'name' => '甲']]];

        $this->actingAs($editor)->postJson('/api/election/namelists', $base)
            ->assertStatus(422)->assertJsonValidationErrors('validUntil');
        $this->actingAs($editor)->postJson('/api/election/namelists', $base + ['validUntil' => now('Europe/Berlin')->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonValidationErrors('validUntil');
    }

    public function test_saving_a_result_counts_votes_from_the_log(): void
    {
        $list = $this->namelist();
        $user = $this->user();

        $response = $this->actingAs($user)->postJson('/api/election/results', [
            'title' => 'Wahl 2026',
            'heldOn' => '2026-12-11',
            'namelistId' => $list->id,
            'namelistTitle' => $list->title,
            'votesPerBallot' => 2,
            'candidates' => $list->candidates,
            // two ballots: AA+BB, then BB+CC
            'log' => [-1, 0, 1, -1, 1, 2],
        ])->assertOk();

        $result = Result::findOrFail($response->json('result.id'));
        $this->assertSame(2, $result->ballots);
        $this->assertSame(4, $result->total_votes);
        $this->assertSame([1, 2, 1], array_column($result->data['candidates'], 'votes'));

        $this->actingAs($user)->getJson("/api/election/results/{$result->id}")
            ->assertOk()->assertJsonPath('result.candidates.1.votes', 2)->assertJsonPath('result.votesPerBallot', 2);

        // Editing the name list afterwards does not change the saved result.
        $list->update(['candidates' => [['code' => 'ZZ', 'name' => '别人']]]);
        $this->assertSame('甲一', $result->fresh()->data['candidates'][0]['name']);
    }

    public function test_saved_results_cannot_be_changed(): void
    {
        $user = $this->user(['election', 'election_namelist', 'admin']);
        $id = $this->actingAs($user)->postJson('/api/election/results', [
            'title' => 'T', 'heldOn' => '2026-12-11', 'votesPerBallot' => 1,
            'candidates' => [['code' => 'A', 'name' => '甲']], 'log' => [-1, 0],
        ])->json('result.id');

        $this->actingAs($user)->putJson("/api/election/results/{$id}", ['title' => 'X'])->assertStatus(405);
        $this->actingAs($user)->deleteJson("/api/election/results/{$id}")->assertStatus(405);
        $this->assertSame('T', Result::find($id)->title);
    }

    public function test_log_must_match_the_candidates(): void
    {
        $this->actingAs($this->user())->postJson('/api/election/results', [
            'title' => 'T', 'heldOn' => '2026-12-11', 'votesPerBallot' => 1,
            'candidates' => [['code' => 'A', 'name' => '甲']], 'log' => [-1, 5],
        ])->assertStatus(422);
    }
}
