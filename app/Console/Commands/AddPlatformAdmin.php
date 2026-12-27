<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use App\Models\User;
use Illuminate\Support\Facades\DB;

#[Signature('platform:admin:add {email : Email address of an existing user account}')]
#[Description('Add an existing user to the explicit platform administrator allowlist')]
class AddPlatformAdmin extends Command
{
    public function handle(): int
    {
        $user = User::query()->where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No user account was found for that email. Create and verify the account first.');

            return self::FAILURE;
        }

        $wasAdded = DB::table('platform_admins')->insertOrIgnore(['user_id' => $user->id, 'created_at' => now()]) === 1;
        if ($wasAdded) {
            DB::table('platform_admin_activity_logs')->insert([
                'user_id' => $user->id, 'action' => 'platform_admin.added', 'subject_type' => 'user',
                'subject_id' => $user->id, 'safe_metadata' => json_encode(['provisioned_by' => 'artisan']), 'created_at' => now(),
            ]);
        }
        $this->info($wasAdded ? 'Platform administrator access added.' : 'This user is already a platform administrator.');

        return self::SUCCESS;
    }
}
