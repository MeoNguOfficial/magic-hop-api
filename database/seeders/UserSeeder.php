<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // -------------------------------------------------------------
    }

    private function createUserIfMissing(array $attributes): void
    {
        DB::transaction(function () use ($attributes) {
            $user = User::firstOrCreate(['username' => $attributes['username']], $attributes);

            if ($user->wasRecentlyCreated) {
                $user->setting()->create();
            }
        });
    }
}
