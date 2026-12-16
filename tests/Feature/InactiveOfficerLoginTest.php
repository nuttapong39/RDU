<?php

namespace Tests\Feature;

use App\Database\RduDatabaseConnectionFactory;
use App\Services\DatabaseConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A HOSxP account that was switched off (officer.officer_active = 'N') must not open RDU either. */
class InactiveOfficerLoginTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seedDrugCodeSets = false;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.fake_hosxp' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']]);
        $hosxp = DB::connection('fake_hosxp');
        $hosxp->statement('CREATE TABLE officer (officer_login_name TEXT, officer_login_password_md5 TEXT, officer_login_password TEXT, officer_name TEXT, officer_active TEXT)');
        foreach (['working' => 'Y', 'left' => 'N', 'left_lower' => 'n ', 'unknown' => null] as $login => $active) {
            $hosxp->table('officer')->insert(['officer_login_name' => $login, 'officer_login_password_md5' => md5('pass'),
                'officer_name' => $login, 'officer_active' => $active]);
        }

        $this->mock(DatabaseConfigService::class, fn ($m) => $m->shouldReceive('hasConfig')->andReturnTrue());
        $this->mock(RduDatabaseConnectionFactory::class, fn ($m) => $m->shouldReceive('make')->andReturn($hosxp));
    }

    #[DataProvider('officers')]
    public function test_only_an_account_still_in_use_signs_in(string $login, bool $allowed): void
    {
        $this->post('/login', ['username' => $login, 'password' => 'pass']);

        $allowed ? $this->assertAuthenticated() : $this->assertGuest();
    }

    public static function officers(): array
    {
        return [
            'in use'                   => ['working', true],
            'switched off'             => ['left', false],
            'switched off, odd spacing' => ['left_lower', false],
            'never filled in'          => ['unknown', true],
        ];
    }

    public function test_the_answer_is_the_same_as_for_a_wrong_password(): void
    {
        $this->from('/login')->post('/login', ['username' => 'left', 'password' => 'pass'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['username' => 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง']);
    }
}
