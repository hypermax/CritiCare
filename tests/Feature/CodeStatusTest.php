<?php

namespace Tests\Feature;

use App\Models\CodeStatus;
use App\Models\Hospitalization;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CodeStatusTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RoleSeeder::class);
    }

    private function user(string $code): User
    {
        return User::factory()->create(['role_id' => Role::where('code', $code)->value('id')]);
    }

    private function admit(User $user, string $ipp = 'IPP-1', int $bed = 1): Hospitalization
    {
        $this->actingAs($user)->post(route('admissions.store'), [
            'record_number' => $ipp, 'first_name' => 'Ali', 'last_name' => 'Test',
            'birth_date' => '1960-01-01', 'sex_category' => 'M', 'bed_number' => $bed,
        ]);

        return Hospitalization::latest('id')->first();
    }

    public function test_senior_records_code_status(): void
    {
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);

        $this->actingAs($senior)
            ->post(route('code-status.store', $stay), ['code_status_category' => 'dnr', 'comment' => 'Décision collégiale'])
            ->assertRedirect(route('patients.show', $stay->patient_id));

        $cs = CodeStatus::first();
        $this->assertSame($stay->patient_id, $cs->patient_id);
        $this->assertSame('dnr', $cs->code_status_category);
        $this->assertSame(CodeStatus::CHOICES['dnr'], $cs->code_status_name);
        $this->assertSame($cs->id, $stay->fresh()->currentCodeStatus()->id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'code_status.changed']);
    }

    public function test_junior_and_nurse_cannot_record(): void
    {
        $stay = $this->admit($this->user('SENIOR'));

        foreach (['JUNIOR', 'NURSE', 'INTERN'] as $role) {
            $this->actingAs($this->user($role))
                ->post(route('code-status.store', $stay), ['code_status_category' => 'full'])
                ->assertForbidden();
        }
        $this->assertDatabaseCount('code_status', 0);
    }

    public function test_other_requires_label_and_category_is_validated(): void
    {
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);

        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'other'])
            ->assertSessionHasErrors('other_label');
        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'udnr'])
            ->assertSessionHasErrors('code_status_category');

        $this->actingAs($senior)->post(route('code-status.store', $stay), [
            'code_status_category' => 'other', 'other_label' => 'Pas d’épuration extrarénale',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Pas d’épuration extrarénale', CodeStatus::first()->code_status_name);
    }

    public function test_new_decision_replaces_previous_and_history_is_kept(): void
    {
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);

        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'full']);
        $this->travel(1)->hours();
        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'dnr_or_dni']);
        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'dnr_or_dni'])
            ->assertSessionHasErrors('code_status_category');

        $this->assertDatabaseCount('code_status', 2);
        $this->assertSame('dnr_or_dni', $stay->fresh()->currentCodeStatus()->code_status_category);
    }

    public function test_previous_stay_status_is_not_carried_over(): void
    {
        $senior = $this->user('SENIOR');
        $stay1 = $this->admit($senior);
        $this->actingAs($senior)->post(route('code-status.store', $stay1), ['code_status_category' => 'and']);
        $this->actingAs($senior)->put(route('discharges.update', $stay1), [
            'outcome' => 'transferred', 'discharge_destination' => 'Cardiologie',
        ]);

        $this->travel(2)->days();
        $stay2 = $this->admit($senior);

        $this->assertNotSame($stay1->id, $stay2->id);
        $this->assertNull($stay2->fresh()->currentCodeStatus());
    }

    public function test_cannot_record_on_closed_stay(): void
    {
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);
        $this->actingAs($senior)->put(route('discharges.update', $stay), [
            'outcome' => 'transferred', 'discharge_destination' => 'Cardiologie',
        ]);

        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'full']);
        $this->assertDatabaseCount('code_status', 0);
    }

    public function test_pages_render(): void
    {
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);
        $this->actingAs($senior)->post(route('code-status.store', $stay), ['code_status_category' => 'dni_only']);

        $this->actingAs($senior)->get(route('patients.show', $stay->patient_id))
            ->assertOk()->assertSee('Statut de réanimation')->assertSee('DNI');
        $this->actingAs($senior)->get(route('dashboard'))->assertOk()->assertSee('DNI');
        $this->actingAs($senior)->get(route('code-status.create', $stay))->assertOk();
    }
}
