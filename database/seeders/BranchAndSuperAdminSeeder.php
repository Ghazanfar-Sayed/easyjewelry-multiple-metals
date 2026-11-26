<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Party;
use App\Models\Role;
use App\Models\User;
use App\Support\Metal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class BranchAndSuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $user = User::firstOrNew([
                'useremail' => config('legacy.seed_admin.email'),
            ]);

            if (! $user->exists) {
                $password = config('legacy.seed_admin.password');

                if (! is_string($password) || $password === '') {
                    throw new RuntimeException('Set SEED_ADMIN_PASSWORD in .env before seeding a new super admin.');
                }

                $user->fill([
                    'username' => config('legacy.seed_admin.name'),
                    'password' => Hash::make($password),
                    'last_activity' => now(),
                    'ipv4' => '',
                    'info' => '',
                    'notes' => '',
                    'color' => '',
                    'dppicid' => 0,
                ]);
            }

            // The legacy permission system reserves role 1 for unrestricted access.
            Role::updateOrCreate(['id' => Role::ADMIN], [
                'name' => 'Super Admin',
                'allowedurls' => 'all',
            ]);

            foreach (['Main Branch', 'Branch 2', 'Branch 3'] as $name) {
                $branch = Branch::firstOrCreate(['name' => $name], [
                    'email' => '',
                    'landline_number' => '',
                    'mobile_number' => '',
                    'address' => '',
                ]);

                // every branch trades at least one metal (tbl_branch_metal_type); Gold by default
                if (! $branch->metalTypes()->exists()) {
                    $branch->metalTypes()->attach(Metal::GOLD);
                }
            }

            Party::ensureShareholders();

            $user->fill([
                'role' => Role::ADMIN,
                'branch' => 0,
                'deleted' => 0,
            ])->save();
        });
    }
}
