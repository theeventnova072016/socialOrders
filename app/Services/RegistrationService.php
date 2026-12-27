<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RegistrationService
{
    public function register(string $name, string $email, string $password, string $businessName): User
    {
        return DB::transaction(function () use ($name, $email, $password, $businessName): User {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
            ]);

            $business = Business::create([
                'name' => $businessName,
                'slug' => $this->slug($businessName),
                'owner_id' => $user->id,
                'email' => $email,
                'timezone' => 'Asia/Karachi',
                'currency' => 'PKR',
            ]);

            $business->members()->attach($user->id, ['role' => 'owner', 'is_active' => true]);
            DB::table('warehouses')->insert(['business_id' => $business->id, 'name' => 'Main warehouse', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

            return $user;
        });
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'business';
        $slug = $base;
        $suffix = 1;

        while (Business::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
