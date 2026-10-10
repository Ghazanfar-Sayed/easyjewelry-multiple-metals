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
            $profiles = [
                ['Retail Customer', 1, 0, 0, 0, 0],
                ['Retail Debit Customer', 1, 1500, 1, 0, 0],
                ['Retail Credit Customer', 1, 750, 0, 0, 0],
                ['Wholesale Customer', 2, 5000, 1, 25, 1],
                ['Gold Supplier', 2, 5000, 0, 25, 0],
                ['Online Customer', 5, 0, 0, 0, 0],
                ['Equity Partner', 3, 0, 0, 0, 0],
                ['Tourist Customer', 1, 0, 0, 0, 0],
            ];

            foreach ($branches as $branchIndex => $branch) {
                foreach ($profiles as $index => [$label, $type, $amount, $amountSide, $metal, $metalSide]) {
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
                        'currency_opening_balance' => $amount,
                        'currency_opening_creditdebit' => $amountSide,
                        'metal_opening_balance' => $metal,
                        'metal_opening_creditdebit' => $metalSide,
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
