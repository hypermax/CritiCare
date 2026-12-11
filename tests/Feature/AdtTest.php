<?php

namespace Tests\Feature;

use App\Models\Adt;
use App\Models\Hospitalization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdtTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function userWithRole(string $code): User
    {
        $this->seed(RoleSeeder::class);

        return User::factory()->create([
            'role_id' => Role::where('code', $code)->value('id'),
        ]);
    }

    private function admit(User $user, int $bed = 1): Hospitalization
    {
        $this->actingAs($user)->post(route('admissions.store'), [
            'record_number' => 'IPP-'.$bed,
            'first_name'    => 'Ali',
            'last_name'     => 'Test',
            'birth_date'    => '1970-01-01',
            'sex_category'  => 'M',
            'bed_number'    => $bed,
        ])->assertRedirect(route('dashboard'));

        return Hospitalization::latest('id')->first();
    }

    public function test_admission_opens_an_icu_adt_segment(): void
    {
        $stay = $this->admit($this->userWithRole('SENIOR'), 3);

        $this->assertDatabaseCount('adt', 1);
        $adt = $stay->adtMovements()->first();
        $this->assertSame('icu', $adt->location_category);
        $this->assertSame('3', $adt->bed_id);
        $this->assertNull($adt->out_dttm);
    }

    public function test_bed_change_closes_segment_and_opens_new_one(): void
    {
        $user = $this->userWithRole('NURSE');
        $stay = $this->admit($user, 1);
        $this->travel(2)->hours();

        $this->actingAs($user)
            ->put(route('bed-transfers.update', $stay), ['bed_number' => 5, 'room_id' => 'Box 2'])
            ->assertRedirect(route('patients.show', $stay->patient_id));

        $moves = $stay->fresh()->adtMovements;
        $this->assertCount(2, $moves);
        $this->assertNotNull($moves[0]->out_dttm);
        $this->assertSame('5', $moves[1]->bed_id);
        $this->assertSame('Box 2', $moves[1]->room_id);
        $this->assertNull($moves[1]->out_dttm);
        $this->assertSame('5', (string) $stay->fresh()->bed_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'adt.bed_changed']);
    }

    public function test_cannot_move_to_occupied_bed(): void
    {
        $user = $this->userWithRole('SENIOR');
        $stayA = $this->admit($user, 1);
        $this->admit($user, 2);

        $this->actingAs($user)
            ->put(route('bed-transfers.update', $stayA), ['bed_number' => 2])
            ->assertSessionHasErrors('bed_number');

        $this->assertCount(1, $stayA->fresh()->adtMovements);
    }

    public function test_intern_cannot_change_bed(): void
    {
        $stay = $this->admit($this->userWithRole('SENIOR'), 1);
        $intern = User::factory()->create(['role_id' => Role::where('code', 'INTERN')->value('id')]);

        $this->actingAs($intern)
            ->put(route('bed-transfers.update', $stay), ['bed_number' => 4])
            ->assertForbidden();
    }

    public function test_discharge_closes_open_segment(): void
    {
        $user = $this->userWithRole('SENIOR');
        $stay = $this->admit($user, 1);

        $this->actingAs($user)->put(route('discharges.update', $stay), [
            'outcome' => 'transferred',
            'discharge_destination' => 'Cardiologie',
        ]);

        $this->assertSame(0, Adt::whereNull('out_dttm')->count());
    }

    public function test_patient_page_shows_movements(): void
    {
        $user = $this->userWithRole('SENIOR');
        $stay = $this->admit($user, 7);

        $this->actingAs($user)->get(route('patients.show', $stay->patient_id))
            ->assertOk()
            ->assertSee('Mouvements et lits')
            ->assertSee('Changer de lit');

        $this->actingAs($user)->get(route('bed-transfers.edit', $stay))->assertOk();
    }
}
