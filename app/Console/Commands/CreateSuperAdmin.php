<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Create a super admin, or promote an existing account.
 *
 *   php artisan create:super-admin
 *   php artisan create:super-admin --name="Ada" --email=ada@example.com --password=secret123
 *   php artisan create:super-admin --email=ada@example.com --revoke
 */
class CreateSuperAdmin extends Command
{
    protected $signature = 'create:super-admin
        {--name= : Display name (new accounts only)}
        {--email= : Email address to log in with}
        {--password= : Password (prompted securely when omitted)}
        {--revoke : Remove super admin rights from the account instead}';

    protected $description = 'Create a super admin account, or promote an existing user to super admin';

    public function handle(): int
    {
        if (! Schema::hasColumn('users', 'is_super_admin')) {
            $this->components->error('The database is not up to date. Run `php artisan migrate` first.');

            return self::FAILURE;
        }

        $email = $this->option('email') ?: text(
            label: 'Email address',
            required: true,
            validate: fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) ? null : 'Enter a valid email address.',
        );

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->components->error('Enter a valid email address.');

            return self::INVALID;
        }

        $email = strtolower(trim($email));
        $user = User::where('email', $email)->first();

        if ($this->option('revoke')) {
            return $this->revoke($user, $email);
        }

        if ($user) {
            return $this->promote($user);
        }

        $name = $this->option('name') ?: text(label: 'Name', required: true);
        $password = $this->option('password') ?: password(label: 'Password', required: true, hint: 'At least 8 characters.');

        $validator = Validator::make(
            ['name' => $name, 'password' => $password],
            ['name' => ['required', 'string', 'max:255'], 'password' => ['required', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::INVALID;
        }

        DB::transaction(function () use ($name, $email, $password) {
            User::create(['name' => $name, 'email' => $email, 'password' => $password])
                ->forceFill(['is_super_admin' => true, 'email_verified_at' => now()])
                ->save();
        });

        $this->components->info("Super admin {$email} created. Log in at ".route('login'));

        return self::SUCCESS;
    }

    private function promote(User $user): int
    {
        if ($user->isSuperAdmin()) {
            $this->markVerified($user);
            $this->components->info("{$user->email} is already a super admin.");

            return self::SUCCESS;
        }

        if ($count = $user->sites()->count()) {
            $this->components->warn("{$user->email} owns {$count} ".str('site')->plural($count).'. Super admins don\'t manage sites, so they will be hidden from this account until admin rights are revoked. Use a separate account to keep working with them.');
        }

        if ($this->input->isInteractive() && ! confirm("{$user->email} already has an account. Make it a super admin?", default: true)) {
            $this->components->warn('Nothing changed.');

            return self::FAILURE;
        }

        $user->forceFill(['is_super_admin' => true])->save();
        $this->markVerified($user);

        $this->components->info("{$user->email} is now a super admin.");

        return self::SUCCESS;
    }

    private function revoke(?User $user, string $email): int
    {
        if (! $user) {
            $this->components->error("No account found for {$email}.");

            return self::FAILURE;
        }

        $user->forceFill(['is_super_admin' => false])->save();

        $this->components->info("Super admin rights removed from {$email}.");

        return self::SUCCESS;
    }

    /**
     * Accounts made super admin from the console are trusted: whoever runs
     * the command controls the server, so the email needs no verification.
     */
    private function markVerified(User $user): void
    {
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }
    }
}
