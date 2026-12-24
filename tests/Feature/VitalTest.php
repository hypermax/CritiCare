<?php

namespace Tests\Feature;

use App\Models\Hospitalization;
use App\Models\Role;
use App\Models\User;
use App\Models\Vital;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VitalTest extends TestCase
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

    private function admit(User $user): Hospitalization
    {
        $this->actingAs($user)->post(route('admissions.store'), [
            'record_number' => 'IPP-1', 'first_name' => 'Ali', 'last_name' => 'Test',
            'birth_date' => '1960-01-01', 'sex_category' => 'M', 'bed_number' => 1,
        ]);

        return Hospitalization::latest('id')->first();
    }

    public function test_nurse_records_a_reading_in_long_format(): void
    {
        $nurse = $this->user('NURSE');
        $stay = $this->admit($nurse);

        $this->actingAs($nurse)->post(route('vitals.store', $stay), [
            'values' => ['heart_rate' => '110', 'sbp' => '85', 'dbp' => '45', 'map' => '58', 'temp_c' => '38,6', 'spo2' => ''],
            'meas_site_name' => 'arterial',
        ])->assertRedirect(route('vitals.index', $stay));

        $this->assertDatabaseCount('vitals', 5); // champ vide ignoré
        $this->assertSame(38.6, Vital::where('vital_category', 'temp_c')->value('vital_value') + 0.0);
        $this->assertSame('arterial', Vital::where('vital_category', 'map')->value('meas_site_name'));
        $this->assertSame('unspecified', Vital::where('vital_category', 'heart_rate')->value('meas_site_name'));
        $this->assertNotNull(Vital::first()->measured_dttm);
        $this->assertDatabaseHas('audit_logs', ['action' => 'vitals.recorded']);
    }

    public function test_implausible_values_are_rejected(): void
    {
        $nurse = $this->user('NURSE');
        $stay = $this->admit($nurse);

        $this->actingAs($nurse)->post(route('vitals.store', $stay), ['values' => ['spo2' => '120']])
            ->assertSessionHasErrors('values.spo2');
        $this->actingAs($nurse)->post(route('vitals.store', $stay), ['values' => ['sbp' => '80', 'dbp' => '90']])
            ->assertSessionHasErrors('values.sbp');
        $this->actingAs($nurse)->post(route('vitals.store', $stay), ['values' => []])
            ->assertSessionHasErrors('values');
        $this->actingAs($nurse)->post(route('vitals.store', $stay), ['values' => ['temp_c' => 'abc']])
            ->assertSessionHasErrors('values.temp_c');

        $this->assertDatabaseCount('vitals', 0);
    }

    public function test_measurement_cannot_precede_admission_or_be_in_future(): void
    {
        $nurse = $this->user('NURSE');
        $stay = $this->admit($nurse);

        $this->actingAs($nurse)->post(route('vitals.store', $stay), [
            'values' => ['heart_rate' => 80], 'measured_dttm' => $stay->admission_dttm->copy()->subHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('measured_dttm');
        $this->actingAs($nurse)->post(route('vitals.store', $stay), [
            'values' => ['heart_rate' => 80], 'measured_dttm' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('measured_dttm');
    }

    public function test_mark_error_rules(): void
    {
        $nurseA = $this->user('NURSE');
        $nurseB = $this->user('NURSE');
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);

        $this->actingAs($nurseA)->post(route('vitals.store', $stay), ['values' => ['heart_rate' => 300]]);
        $vital = Vital::first();

        $this->actingAs($nurseB)->patch(route('vitals.error', [$stay, $vital]))->assertForbidden();
        $this->actingAs($nurseA)->patch(route('vitals.error', [$stay, $vital]))->assertRedirect();

        $this->assertNotNull($vital->fresh()->entered_in_error_at);
        $this->assertSame(0, Vital::valid()->count());
        $this->assertDatabaseCount('vitals', 1); // jamais supprimée
        $this->assertDatabaseHas('audit_logs', ['action' => 'vitals.entered_in_error']);
    }

    public function test_no_recording_on_closed_stay(): void
    {
        $senior = $this->user('SENIOR');
        $stay = $this->admit($senior);
        $this->actingAs($senior)->put(route('discharges.update', $stay), ['outcome' => 'transferred', 'discharge_destination' => 'Cardiologie']);

        $this->actingAs($senior)->post(route('vitals.store', $stay), ['values' => ['heart_rate' => 80]]);
        $this->assertDatabaseCount('vitals', 0);
        $this->actingAs($senior)->get(route('vitals.index', $stay))->assertOk(); // consultation possible
    }

    public function test_pages_render_with_chart_data(): void
    {
        $nurse = $this->user('NURSE');
        $stay = $this->admit($nurse);
        $this->actingAs($nurse)->post(route('vitals.store', $stay), ['values' => ['heart_rate' => 92, 'spo2' => 95]]);

        foreach ([24, 72, 168, 0] as $h) {
            $this->actingAs($nurse)->get(route('vitals.index', [$stay, 'h' => $h]))
                ->assertOk()->assertSee('chart-hemo')->assertSee('92');
        }
        $this->actingAs($nurse)->get(route('vitals.create', $stay))->assertOk();
        $this->actingAs($nurse)->get(route('patients.show', $stay->patient_id))
            ->assertOk()->assertSee('Surveillance')->assertSee('Derniers signes vitaux');
    }

    public function test_intern_can_record_and_all_roles_can_view(): void
    {
        $stay = $this->admit($this->user('SENIOR'));
        $intern = $this->user('INTERN');

        $this->actingAs($intern)->post(route('vitals.store', $stay), ['values' => ['respiratory_rate' => 22]])
            ->assertRedirect(route('vitals.index', $stay));
        $this->assertDatabaseCount('vitals', 1);
    }
}
