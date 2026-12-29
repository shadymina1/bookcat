<?php

namespace App\Console\Commands;

use App\Models\BusinessAccount;
use Illuminate\Console\Command;

/**
 * Sets a new password for an existing admin account.
 *
 * Like bookcat:create-admin, it can read the password from BOOKCAT_ADMIN_PASSWORD
 * (--password-from-config) for servers that cannot prompt. It only touches admin and
 * super admin accounts, and says plainly what it did.
 */
class ResetAdminPassword extends Command
{
    protected $signature = 'bookcat:reset-admin-password
        {email : The login email of the existing admin}
        {--password-from-config : Read the new password from BOOKCAT_ADMIN_PASSWORD instead of asking}';

    protected $description = 'Set a new password for an existing admin account';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $fromConfig = (bool) $this->option('password-from-config');

        $account = BusinessAccount::where('email', $email)->first();

        if (! $account) {
            $this->error('No account with that email. Nothing was changed.');

            return self::FAILURE;
        }

        if (! in_array($account->role, [BusinessAccount::ROLE_ADMIN, BusinessAccount::ROLE_SUPER_ADMIN], true)) {
            $this->error('That account is not an admin. Nothing was changed.');

            return self::FAILURE;
        }

        if ($fromConfig) {
            $password = (string) config('bookcat_admin.bootstrap_password');

            if (strlen($password) < 12) {
                $this->error('BOOKCAT_ADMIN_PASSWORD is not set, or is shorter than 12 characters. Set it, redeploy, then run this again.');

                return self::FAILURE;
            }
        } else {
            $password = (string) $this->secret('New password (at least 12 characters)');

            if (strlen($password) < 12) {
                $this->error('The password must be at least 12 characters.');

                return self::FAILURE;
            }

            if ($password !== (string) $this->secret('Confirm password')) {
                $this->error('The two passwords do not match.');

                return self::FAILURE;
            }
        }

        // The model casts password as hashed, so this stores a hash, never the plain text.
        $account->forceFill(['password' => $password])->save();

        $this->info("Password updated for {$email}. You can sign in with it now.");

        if ($fromConfig) {
            $this->warn('Now DELETE the BOOKCAT_ADMIN_PASSWORD variable and redeploy, so the password is not left on the server.');
        }

        return self::SUCCESS;
    }
}
