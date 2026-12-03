<?php

namespace Tests\Feature\AnimalHealth;

use App\Models\AnimalHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** F17 T2: the rules in AnimalHealthRecordPolicy, asked directly through the Gate. */
class AnimalHealthRecordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_farmers_may_use_the_workspace(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->withRoles(Role::FARMER, Role::BUYER)->create())->allows('create', AnimalHealthRecord::class));
        $this->assertFalse(Gate::forUser(User::factory()->withRoles(Role::VETERINARIAN, Role::BUYER)->create())->allows('create', AnimalHealthRecord::class));
    }

    public function test_the_owner_may_view_another_farmer_gets_not_found_and_a_non_farmer_gets_forbidden(): void
    {
        $record = AnimalHealthRecord::factory()->create();

        $this->assertTrue(Gate::forUser($record->farmer)->inspect('view', $record)->allowed());

        $otherFarmer = Gate::forUser(User::factory()->withRoles(Role::FARMER)->create())->inspect('view', $record);
        $this->assertSame([false, 404], [$otherFarmer->allowed(), $otherFarmer->status()]);

        $vet = Gate::forUser(User::factory()->withRoles(Role::VETERINARIAN)->create())->inspect('view', $record);
        $this->assertSame([false, null], [$vet->allowed(), $vet->status()]); // plain deny = 403
    }
}
