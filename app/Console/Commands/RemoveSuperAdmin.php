<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:remove-super-admin')]
#[Description('Remove super-admin privileges from a user')]
class RemoveSuperAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = $this->ask('Email address of the super admin to update');

        if (! is_string($email) || blank($email)) {
            $this->components->error('An email address is required.');

            return self::FAILURE;
        }

        $updated = User::query()
            ->where('email', $email)
            ->update(['is_super_admin' => false]);

        if ($updated === 0) {
            $this->components->error('No user was found with that email address.');

            return self::FAILURE;
        }

        $this->components->info('Super-admin privileges removed successfully.');

        return self::SUCCESS;
    }
}
