<?php

namespace Tests\Feature\Insemination;

use App\Models\Cattle;
use App\Models\InseminationRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\CattleAgentPermissionService;
use App\Services\InseminationRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class InseminationCorrectionHttpTest extends TestCase
{
    use RefreshDatabase;

    private function original(): array
    {
        Storage::fake('local');
        $cow = Cattle::factory()->create();
        $agent = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        app(CattleAgentPermissionService::class)->grant($cow->farmer, $cow, $agent);
        $service = app(InseminationRecordService::class);
        $session = app('session.store');
        $review = $service->preview($agent, $cow, 'SEMEN-ORIGINAL', $session);
        $record = $service->create($agent, $cow, [
            'service_date' => now('Asia/Dhaka')->toDateString(),
            'sire_reference' => 'SEMEN-ORIGINAL',
            'cost' => '500.00',
            'submission_token' => (string) Str::uuid(),
            'review_token' => $review['token'],
            'acknowledged' => true,
        ], $session);

        return [$cow, $agent, $record];
    }

    private function changes(InseminationRecord $record, array $overrides = []): array
    {
        return array_replace([
            'intent' => 'save',
            'version' => $record->version,
            'service_date' => $record->service_date->toDateString(),
            'sire_reference' => $record->sire_reference,
            'cost' => '450.00',
            'reason' => 'Incorrect receipt amount',
        ], $overrides);
    }

    public function test_owner_can_read_both_versions_but_cannot_correct(): void
    {
        [$cow, $agent, $record] = $this->original();
        $this->actingAs($agent)->get(route('inseminations.edit', $record))->assertOk();
        $this->patch(route('inseminations.update', $record), $this->changes($record))->assertRedirect(route('inseminations.show', $record));
        $this->assertSame(2, $record->fresh()->version);
        $this->assertSame('500.00', $record->revisions()->sole()->snapshot['cost']);
        $this->actingAs($cow->farmer)->get(route('inseminations.show', $record))->assertOk()
            ->assertSee('450.00')->assertSee('500.00')->assertSee('Incorrect receipt amount');
        $this->get(route('inseminations.edit', $record))->assertNotFound();
        $this->patch(route('inseminations.update', $record), [])->assertNotFound();
    }

    public function test_changed_sire_needs_review_and_acknowledgement(): void
    {
        [, $agent, $record] = $this->original();
        $url = route('inseminations.update', $record);
        $draft = $this->changes($record, ['sire_reference' => 'SEMEN-NEW']);
        $review = $this->actingAs($agent)->patch($url, $draft)->assertOk()->viewData('review');
        $this->assertSame(1, $record->fresh()->version);
        $review = $this->patch($url, $draft + ['review_token' => $review['token']])->assertOk()->viewData('review');
        $this->assertSame(1, $record->fresh()->version);
        $this->patch($url, $draft + ['review_token' => $review['token'], 'acknowledged' => '1'])->assertRedirect(route('inseminations.show', $record));
        $this->assertSame('SEMEN-NEW', $record->fresh()->sire_reference);
        $this->assertSame('SEMEN-ORIGINAL', $record->revisions()->sole()->snapshot['sire_reference']);
    }

    public function test_another_shared_agent_and_revoked_agent_cannot_read_or_correct_record(): void
    {
        [$cow, $agent, $record] = $this->original();
        $other = User::factory()->withRoles(Role::INSEMINATION_AGENT)->create();
        $permissions = app(CattleAgentPermissionService::class);
        $permissions->grant($cow->farmer, $cow, $other);
        $this->actingAs($other)->get(route('inseminations.show', $record))->assertNotFound();
        $this->get(route('inseminations.edit', $record))->assertNotFound();
        $this->patch(route('inseminations.update', $record), [])->assertNotFound();
        $permissions->revoke($cow->farmer, $cow, $agent);
        $this->actingAs($agent)->get(route('inseminations.show', $record))->assertNotFound();
        $this->patch(route('inseminations.update', $record), [])->assertNotFound();
        $this->assertSame(1, $record->fresh()->version);
    }
}
