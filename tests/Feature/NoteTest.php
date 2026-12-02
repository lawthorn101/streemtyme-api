<?php

namespace Tests\Feature;

use App\Models\Note;
use App\Models\Profile;
use App\Models\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_profile_can_create_a_general_note(): void
    {
        $profile = Profile::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->postJson('/api/notes', ['body' => 'Rewatch this before the finale.'])
            ->assertStatus(201)
            ->assertJsonPath('body', 'Rewatch this before the finale.')
            ->assertJsonPath('title_id', null);
    }

    public function test_a_profile_can_create_a_note_attached_to_a_title(): void
    {
        $profile = Profile::factory()->create();
        $title = Title::factory()->create();

        $this->withToken($this->profileToken($profile))
            ->postJson('/api/notes', ['title_id' => $title->id, 'body' => 'Great finale.'])
            ->assertStatus(201)
            ->assertJsonPath('title_id', $title->id);
    }

    public function test_listing_notes_only_returns_the_active_profiles_own_notes(): void
    {
        $profile = Profile::factory()->create();
        $otherProfile = Profile::factory()->create();
        Note::factory()->for($profile)->create(['body' => 'Mine']);
        Note::factory()->for($otherProfile)->create(['body' => 'Not mine']);

        $this->withToken($this->profileToken($profile))
            ->getJson('/api/notes')
            ->assertStatus(200)
            ->assertJsonCount(1)
            ->assertJsonPath('0.body', 'Mine');
    }

    public function test_notes_can_be_filtered_by_title(): void
    {
        $profile = Profile::factory()->create();
        $titleA = Title::factory()->create();
        $titleB = Title::factory()->create();
        Note::factory()->for($profile)->create(['title_id' => $titleA->id]);
        Note::factory()->for($profile)->create(['title_id' => $titleB->id]);

        $this->withToken($this->profileToken($profile))
            ->getJson("/api/notes?title_id={$titleA->id}")
            ->assertStatus(200)
            ->assertJsonCount(1);
    }

    public function test_a_profile_cannot_view_another_profiles_note(): void
    {
        $owner = Profile::factory()->create();
        $intruder = Profile::factory()->create();
        $note = Note::factory()->for($owner)->create();

        $this->withToken($this->profileToken($intruder))
            ->getJson("/api/notes/{$note->id}")
            ->assertStatus(403);
    }

    public function test_a_profile_cannot_update_another_profiles_note(): void
    {
        $owner = Profile::factory()->create();
        $intruder = Profile::factory()->create();
        $note = Note::factory()->for($owner)->create();

        $this->withToken($this->profileToken($intruder))
            ->patchJson("/api/notes/{$note->id}", ['body' => 'Hijacked'])
            ->assertStatus(403);
    }

    public function test_a_profile_can_update_its_own_note(): void
    {
        $profile = Profile::factory()->create();
        $note = Note::factory()->for($profile)->create(['body' => 'Original']);

        $this->withToken($this->profileToken($profile))
            ->patchJson("/api/notes/{$note->id}", ['body' => 'Updated'])
            ->assertStatus(200)
            ->assertJsonPath('body', 'Updated');
    }

    public function test_a_profile_can_delete_its_own_note(): void
    {
        $profile = Profile::factory()->create();
        $note = Note::factory()->for($profile)->create();

        $this->withToken($this->profileToken($profile))
            ->deleteJson("/api/notes/{$note->id}")
            ->assertStatus(204);

        $this->assertDatabaseCount('notes', 0);
    }

    public function test_an_account_only_token_cannot_create_a_note(): void
    {
        $profile = Profile::factory()->create();

        $this->withToken($profile->user->createToken('login', ['account'])->plainTextToken)
            ->postJson('/api/notes', ['body' => 'Should not work'])
            ->assertStatus(403);
    }
}
