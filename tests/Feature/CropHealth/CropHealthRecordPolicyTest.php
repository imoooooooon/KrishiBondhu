<?php

namespace Tests\Feature\CropHealth;

use App\Models\CropHealthRecord;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/** F16 T2: the rules in CropHealthRecordPolicy, asked directly through the Gate. */
class CropHealthRecordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_farmers_may_use_the_workspace(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->withRoles(Role::FARMER, Role::BUYER)->create())->allows('create', CropHealthRecord::class));
        $this->assertFalse(Gate::forUser(User::factory()->withRoles(Role::BUYER, Role::VETERINARIAN)->create())->allows('create', CropHealthRecord::class));
    }

    public function test_the_owner_may_view_another_farmer_gets_not_found_and_a_non_farmer_gets_forbidden(): void
    {
        $record = CropHealthRecord::factory()->create();

        $this->assertTrue(Gate::forUser($record->farmer)->inspect('view', $record)->allowed());

        $otherFarmer = Gate::forUser(User::factory()->withRoles(Role::FARMER)->create())->inspect('view', $record);
        $this->assertSame([false, 404], [$otherFarmer->allowed(), $otherFarmer->status()]);

        $buyer = Gate::forUser(User::factory()->withRoles(Role::BUYER)->create())->inspect('view', $record);
        $this->assertSame([false, null], [$buyer->allowed(), $buyer->status()]); // plain deny = 403
    }
}
