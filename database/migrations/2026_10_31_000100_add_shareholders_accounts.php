<?php

use App\Models\Account;
use App\Models\Party;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A Shareholders account per branch (tbl_account.type 11, App\Models\Account): the total of the
 * branch's partner parties. Nothing moves: the parties keep what they hold.
 *
 * The default partner parties named just "Shareholders" take their branch's name, so they read
 * differently from the account.
 */
return new class extends Migration
{
    public function up(): void
    {
        $branches = DB::table('tbl_branch')->pluck('name', 'id');

        $parties = DB::table('tbl_party')
            ->where('is_system', 1)
            ->where('party_name', Party::DEFAULT_SHAREHOLDER_NAME)
            ->get(['id', 'branch']);

        foreach ($parties as $party) {
            if (isset($branches[$party->branch])) {
                DB::table('tbl_party')->where('id', $party->id)->update([
                    'party_name' => Party::DEFAULT_SHAREHOLDER_NAME.' - '.$branches[$party->branch],
                ]);
            }
        }

        Account::ensureShareholders();
    }

    public function down(): void
    {
        DB::table('tbl_account')->where('type', Account::SHAREHOLDERS)->delete();
    }
};
