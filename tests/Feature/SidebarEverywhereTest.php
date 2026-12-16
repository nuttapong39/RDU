<?php

namespace Tests\Feature;

use App\DataSources\MockRduDataSource;
use App\DataSources\RduDataSourceInterface;
use App\Models\User;
use App\Services\SetupState;
use Database\Seeders\RduIndicatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

/** The settings pages look like every other module: the same sidebar, KPI list included. */
class SidebarEverywhereTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;
    protected string $seeder = RduIndicatorSeeder::class;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function admin(): User
    {
        return User::create(['name' => 'Admin', 'username' => 'nuttapong', 'email' => 'a@example.test', 'password' => 'x']);
    }

    public static function modulePages(): array
    {
        return [
            'database'         => ['admin.database.show'],
            'code set editors' => ['admin.drug-code-editors.index'],
            'facility'         => ['admin.facility.show'],
            'drug code sets'   => ['drug-code-sets.index'],
        ];
    }

    /** @dataProvider modulePages */
    public function test_the_page_has_the_sidebar_with_the_kpi_list_and_asks_hosxp_for_nothing(string $route): void
    {
        $this->app->instance(RduDataSourceInterface::class, new class extends MockRduDataSource {
            public function getNumerator(string $kpiCode, int $year, int $month): int { throw new LogicException('queried HOSxP'); }
            public function getDenominator(string $kpiCode, int $year, int $month): int { throw new LogicException('queried HOSxP'); }
            public function getDetails(string $kpiCode, int $year, int $month): Collection { throw new LogicException('queried HOSxP'); }
        });

        $this->actingAs($this->admin())->get(route($route))
            ->assertOk()
            ->assertSee('id="rduSidebar"', false)
            ->assertSee('href="'.route('dashboard.kpi', 'KPI01').'"', false)
            ->assertSee('ยาปฏิชีวนะ');
    }

    public function test_during_first_time_setup_the_database_page_has_no_sidebar(): void
    {
        $this->mock(SetupState::class, function ($mock) {
            $mock->shouldReceive('isComplete')->andReturn(false);
            $mock->shouldReceive('isAdmin')->andReturn(true);
            $mock->shouldReceive('sessionAuthorized', 'mayUseWizard')->andReturn(true);
            $mock->shouldReceive('tablesChecked')->andReturn(false);
        });

        $this->actingAs($this->admin())->get(route('admin.database.show'))
            ->assertOk()
            ->assertDontSee('id="rduSidebar"', false)
            ->assertSee('ตัวช่วยติดตั้ง');
    }
}
