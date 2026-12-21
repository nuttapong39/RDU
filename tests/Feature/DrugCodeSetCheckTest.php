<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DrugCodeSetEditor;
use App\Models\User;
use App\Services\DrugCodeSetService;
use App\Services\RduQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** docs/plans/pharmacist-review-tools.md, set 1: the checker on the settings page. It warns; the pharmacist decides. */
class DrugCodeSetCheckTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedDrugCodeSets = false;

    protected bool $seed = true;
    protected string $seeder = \Database\Seeders\RduIndicatorSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();

        $row = fn (string $icode, string $name, string $generic, string $category, string $form = 'TABLETS') => [
            'icode' => $icode, 'name' => $name, 'strength' => '', 'units' => '', 'dosageform' => $form, 'generic_name' => $generic,
            'trade_name' => '', 'drugcategory' => $category, 'therapeuticgroup' => '', 'antibiotic' => true, 'active' => true,
        ];
        $this->partialMock(RduQueryService::class, function ($mock) use ($row) {
            $mock->shouldReceive('drugCatalog')->andReturn([
                $row('1000001', 'Itraconazole', 'ITRACONAZOLE', 'ANTIFUNGALS'),
                $row('1000002', 'Amoxicillin', 'AMOXICILLIN', 'ANTIBIOTICS'),
                $row('1000003', 'Enalapril', 'ENALAPRIL', ''),
            ]);
        });

        app(DrugCodeSetService::class)->save('antibiotic', [['code' => '1000001', 'attribute' => null]], 0, null);
    }

    // Not the factory: its Faker userName() fails without the intl extension (known baseline failure).
    private function user(string $username): User
    {
        return User::firstOrCreate(['username' => $username], [
            'name' => "User {$username}", 'email' => "{$username}@example.test", 'password' => 'password',
        ]);
    }

    private function editor(): User
    {
        $user = $this->user('pharmacist1');
        DrugCodeSetEditor::firstOrCreate(["user_id" => $user->id]);

        return $user;
    }

    public function test_an_editor_gets_the_findings_for_the_saved_set(): void
    {
        $this->actingAs($this->editor())->getJson(route('drug-code-sets.check', ['set' => 'antibiotic']))
            ->assertOk()
            ->assertJsonCount(2, 'findings')
            ->assertJsonPath('findings.0.code', '1000001')
            ->assertJsonPath('findings.0.kind', 'not_antibiotic')
            ->assertJsonPath('findings.1.code', '1000002')
            ->assertJsonPath('findings.1.kind', 'missing');
    }

    public function test_someone_without_the_grant_cannot_check_or_keep(): void
    {
        $plain = $this->user('plain');

        $this->actingAs($plain)->getJson(route('drug-code-sets.check', ['set' => 'antibiotic']))->assertForbidden();
        $this->actingAs($plain)->postJson(route('drug-code-sets.check-keep', ['set' => 'antibiotic']), ['code' => '1000001'])->assertForbidden();
        $this->assertDatabaseCount('drug_code_set_checks', 0);
    }

    public function test_a_set_that_is_not_checked_is_not_found(): void
    {
        $this->actingAs($this->editor())->getJson(route('drug-code-sets.check', ['set' => 'ics']))->assertNotFound();
        $this->actingAs($this->editor())->postJson(route('drug-code-sets.check-keep', ['set' => 'ics']), ['code' => '1000001'])->assertNotFound();
    }

    public function test_keeping_a_drug_stops_the_warning_and_is_written_to_the_audit_log(): void
    {
        $editor = $this->editor();

        $this->actingAs($editor)->postJson(route('drug-code-sets.check-keep', ['set' => 'antibiotic']), ['code' => '1000001'])->assertOk();

        $this->actingAs($editor)->getJson(route('drug-code-sets.check', ['set' => 'antibiotic']))
            ->assertJsonCount(1, 'findings')->assertJsonPath('findings.0.code', '1000002');
        $this->assertDatabaseHas('drug_code_set_checks', ['set_key' => 'antibiotic', 'code' => '1000001', 'user_id' => $editor->id]);

        $log = AuditLog::where('action', 'drug_code_set.check_keep')->firstOrFail();
        $this->assertSame('drug_code_set:antibiotic', $log->subject);
        $this->assertSame(['code' => '1000001'], $log->new_value);
    }

    public function test_keeping_twice_is_harmless(): void
    {
        $editor = $this->editor();
        $url    = route('drug-code-sets.check-keep', ['set' => 'antibiotic']);

        $this->actingAs($editor)->postJson($url, ['code' => '1000001'])->assertOk();
        $this->actingAs($editor)->postJson($url, ['code' => '1000001'])->assertOk();

        $this->assertDatabaseCount('drug_code_set_checks', 1);
    }

    public function test_a_double_click_on_keep_does_not_fail_on_the_unique_index(): void
    {
        $editor = $this->editor();
        \App\Models\DrugCodeSetCheck::create(['set_key' => 'antibiotic', 'code' => '1000001', 'user_id' => $editor->id]);

        // The row is already there (the other click got in first): still a success, and no second audit entry.
        $this->actingAs($editor)->postJson(route('drug-code-sets.check-keep', ['set' => 'antibiotic']), ['code' => '1000001'])->assertOk();
        $this->assertDatabaseCount('drug_code_set_checks', 1);
        $this->assertSame(0, AuditLog::where('action', 'drug_code_set.check_keep')->count());
    }

    public function test_only_a_code_in_the_hospitals_own_list_can_be_kept(): void
    {
        $this->actingAs($this->editor())->postJson(route('drug-code-sets.check-keep', ['set' => 'antibiotic']), ['code' => '9999999'])
            ->assertStatus(422);
        $this->actingAs($this->editor())->postJson(route('drug-code-sets.check-keep', ['set' => 'antibiotic']), ['code' => "1'; DROP"])
            ->assertStatus(422);
        $this->assertDatabaseCount('drug_code_set_checks', 0);
    }

    public function test_the_editor_page_tells_the_script_where_the_check_is(): void
    {
        $page = $this->actingAs($this->editor())->get(route('drug-code-sets.index'))->assertOk()->getContent();

        $this->assertStringContainsString('"check"', $page);
        $this->assertStringContainsString('"checkable":true', $page);
    }
}
