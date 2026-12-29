<?php

namespace Tests\Feature\Business;

use App\Models\BusinessAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class ResetAdminPasswordCommandTest extends TestCase
{
    use RefreshDatabase;

    /** RefreshDatabase wipes whatever database is configured. Refuse to touch anything but the test one. */
    protected function beforeRefreshingDatabase(): void
    {
        $name = DB::connection()->getDatabaseName();

        if ($name !== 'bookcat_test') {
            throw new RuntimeException("Refusing to run: tests point at '{$name}', not 'bookcat_test'.");
        }
    }

    private function makeAccount(string $role): BusinessAccount
    {
        $account = new BusinessAccount(['name' => 'Someone', 'email' => 'someone@example.test', 'password' => 'the-old-password-1']);
        $account->forceFill(['role' => $role, 'status' => 'active'])->save();

        return $account;
    }

    public function test_resets_a_super_admin_password_from_config(): void
    {
        $this->makeAccount(BusinessAccount::ROLE_SUPER_ADMIN);
        config(['bookcat_admin.bootstrap_password' => 'a-brand-new-password']);

        $this->artisan('bookcat:reset-admin-password', ['email' => 'Someone@Example.test', '--password-from-config' => true])
            ->assertSuccessful();

        $fresh = BusinessAccount::where('email', 'someone@example.test')->firstOrFail();

        $this->assertTrue(Hash::check('a-brand-new-password', $fresh->password));
        $this->assertFalse(Hash::check('the-old-password-1', $fresh->password));
    }

    public function test_resets_with_a_typed_password(): void
    {
        $this->makeAccount(BusinessAccount::ROLE_ADMIN);

        $this->artisan('bookcat:reset-admin-password', ['email' => 'someone@example.test'])
            ->expectsQuestion('New password (at least 12 characters)', 'typed-new-password')
            ->expectsQuestion('Confirm password', 'typed-new-password')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('typed-new-password', BusinessAccount::firstOrFail()->password));
    }

    public function test_refuses_an_unknown_email(): void
    {
        config(['bookcat_admin.bootstrap_password' => 'a-brand-new-password']);

        $this->artisan('bookcat:reset-admin-password', ['email' => 'nobody@example.test', '--password-from-config' => true])
            ->assertFailed();
    }

    public function test_refuses_a_non_admin_account(): void
    {
        $this->makeAccount(BusinessAccount::ROLE_ORGANIZER);
        config(['bookcat_admin.bootstrap_password' => 'a-brand-new-password']);

        $this->artisan('bookcat:reset-admin-password', ['email' => 'someone@example.test', '--password-from-config' => true])
            ->assertFailed();

        $this->assertTrue(Hash::check('the-old-password-1', BusinessAccount::firstOrFail()->password));
    }

    public function test_refuses_a_missing_or_short_config_password(): void
    {
        $this->makeAccount(BusinessAccount::ROLE_SUPER_ADMIN);

        foreach ([null, 'short'] as $value) {
            config(['bookcat_admin.bootstrap_password' => $value]);

            $this->artisan('bookcat:reset-admin-password', ['email' => 'someone@example.test', '--password-from-config' => true])
                ->assertFailed();
        }

        $this->assertTrue(Hash::check('the-old-password-1', BusinessAccount::firstOrFail()->password));
    }
}
