<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Currency;
use App\Models\Party;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TestPartySeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $branches = collect(['Main Branch', 'Branch 2', 'Branch 3'])->map(function ($name) {
                return Branch::where('name', $name)->first()
                    ?? throw new RuntimeException('Run BranchAndSuperAdminSeeder before TestPartySeeder.');
            });
            $currency = Currency::firstOrCreate(['currency_abbreviation' => 'AED'], [
                'exchange_rate' => 1,
                'primary_currency' => Currency::where('primary_currency', 1)->exists() ? 0 : 1,
            ]);

            // Type 2 is used for both business customers and suppliers in the legacy app.
            // A fresh database starts with no party balances: every party opens at zero (a one-sided
            // opening with no shareholder "From" left the books 750 AED per branch out). Enter any
            // opening you want to test through Party Openings, like a real user would.
            $profiles = [
                ['Retail Customer', 1],
                ['Retail Debit Customer', 1],
                ['Retail Credit Customer', 1],
                ['Wholesale Customer', 2],
                ['Gold Supplier', 2],
                ['Online Customer', 5],
                ['Equity Partner', 3],
                ['Tourist Customer', 1],
            ];

            foreach ($branches as $branchIndex => $branch) {
                foreach ($profiles as $index => [$label, $type]) {
                    $number = $branchIndex * count($profiles) + $index + 1;
                    Party::firstOrCreate([
                        'contact_number' => sprintf('+120255501%02d', $number),
                        'currency' => $currency->id,
                        'branch' => $branch->id,
                    ], [
                        'party_name' => 'TEST '.$label.' B'.($branchIndex + 1),
                        'type' => $type,
                        'description' => 'Fictional testing fixture: '.$label.'. Not a real person or business.',
                        'email' => 'test.party.'.sprintf('%02d', $number).'@example.com',
                        'trn' => $type === 2 ? sprintf('100000000000%03d', $number) : '',
                        'opening_edit_date' => '2026-01-01',
                        'opening_editor' => 0,
                        'currency_opening_balance' => 0,
                        'currency_opening_creditdebit' => 0,
                        'metal_opening_balance' => 0,
                        'metal_opening_creditdebit' => 0,
                        'placeofbirth' => 'Dubai',
                        'birthday' => '1990-01-15',
                        'pid' => sprintf('TEST-ID-%03d', $number),
                        'nationality' => 'United Arab Emirates',
                        'resedentialstatus' => $label === 'Tourist Customer' ? 'Tourist' : 'UAE Resident',
                        'address' => 'Test Building '.$number.', Example Street (fictional)',
                        'sourceoffund' => $type === 2 ? 'Business' : 'Savings',
                        'politicalconnection' => 'No',
                        'employmentstatus' => $type === 2 ? 'Self-employed' : 'Employed',
                        'employmentdetails' => 'Fictional test employment',
                    ]);
                }
            }
        });
    }
}
