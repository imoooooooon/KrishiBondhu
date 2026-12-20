<?php

namespace Tests\Feature\Insemination;

use App\Models\Cattle;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InseminationCreateHttpTest extends TestCase
{
    use RefreshDatabase;

    public function test_review_and_acknowledgement_are_required_before_saving(): void
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $agent);
        $url = route('cattle.inseminations.store', $cow);
        $draft = ['service_date' => now('Asia/Dhaka')->toDateString(), 'sire_reference' => 'SEMEN-HTTP-01', 'cost' => '450.00', 'submission_token' => (string) Str::uuid()];
        $this->actingAs($agent)->get(route('cattle.inseminations.create', $cow))->assertOk();
        $preview = $this->post($url, $draft + ['intent' => 'review'])->assertOk()->viewData('review');
        $this->assertDatabaseCount('insemination_records', 0);
        $retry = $this->post($url, $draft + ['intent' => 'save', 'review_token' => $preview['token']])->assertOk()->viewData('review');
        $this->assertDatabaseCount('insemination_records', 0);
        $this->post($url, $draft + ['intent' => 'save', 'review_token' => $retry['token'], 'acknowledged' => '1'])->assertRedirect(route('cattle.inseminations.index', $cow));
        $this->assertDatabaseHas('insemination_records', ['cattle_id' => $cow->id, 'agent_id' => $agent->id, 'sire_reference' => 'SEMEN-HTTP-01']);
        $this->actingAs($cow->farmer)->get(route('cattle.inseminations.index', $cow))->assertOk()->assertSee('SEMEN-HTTP-01');
    }

    public function test_revoked_agent_cannot_save_a_previously_reviewed_pair(): void
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $permissions = app(CattleAgentPermissionService::class);
        $permissions->grant($cow->farmer, $cow, $agent);
        $url = route('cattle.inseminations.store', $cow);
        $draft = ['service_date' => now('Asia/Dhaka')->toDateString(), 'sire_reference' => 'SEMEN-HTTP-02', 'cost' => '450.00', 'submission_token' => (string) Str::uuid()];
        $review = $this->actingAs($agent)->post($url, $draft + ['intent' => 'review'])->assertOk()->viewData('review');
        $permissions->revoke($cow->farmer, $cow, $agent);
        $this->post($url, $draft + ['intent' => 'save', 'review_token' => $review['token'], 'acknowledged' => '1'])->assertNotFound();
        $this->assertDatabaseCount('insemination_records', 0);
    }

    public function test_farmer_cannot_record_their_own_service(): void
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $this->actingAs($cow->farmer)->get(route('cattle.inseminations.create', $cow))->assertNotFound();
        $this->post(route('cattle.inseminations.store', $cow), [])->assertNotFound();
    }
}
