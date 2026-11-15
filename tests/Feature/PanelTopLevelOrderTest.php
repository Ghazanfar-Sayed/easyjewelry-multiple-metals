<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The panel sidebar's top (App\Providers\Filament\AdminPanelProvider): Daily Report, the Audit Log, the
 * System Audit Log, System Alerts and Help, then the Branches group holding one item per branch in id
 * order — together, never mixed with other pages — and then the centers.
 *
 *   APP_ENV=testing vendor/bin/phpunit --no-configuration tests/Feature/PanelTopLevelOrderTest.php
 */
class PanelTopLevelOrderTest extends TestCase
{
    public function test_the_branches_stay_together_and_in_order(): void
    {
        $admin = User::query()->where('role', 1)->where('branch', 0)->where('deleted', 0)->firstOrFail();
        $html = (string) $this->actingAs($admin)->get('/admin/daily-report')->assertOk()->getContent();

        $start = strpos($html, 'fi-sidebar-nav');
        $this->assertNotFalse($start, 'the sidebar is rendered');
        $nav = substr($html, $start);

        $labels = ['Daily Report', 'Audit Log', 'System Audit Log', 'System Alerts', 'Help', 'Branches'];
        foreach (DB::table('tbl_branch')->orderBy('id')->pluck('name') as $branch) {
            $labels[] = e($branch);
        }
        $labels[] = 'Metal Sales'; // the first group of the first center comes after the last branch

        $previous = -1;
        foreach ($labels as $label) {
            // the item's own label span, so "Audit Log" does not match inside "System Audit Log"
            $at = preg_match('/>\s*'.preg_quote($label, '/').'\s*</', $nav, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : false;
            $this->assertNotFalse($at, $label.' is in the sidebar');
            $this->assertGreaterThan($previous, $at, $label.' is out of order');
            $previous = $at;
        }
    }
}
