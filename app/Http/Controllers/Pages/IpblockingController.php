<?php

namespace App\Http\Controllers\Pages;

use App\Models\IpRule;
use App\Services\IpBlocking\CountryLookup;
use App\Services\IpBlocking\IpBlocker;
use App\Services\IpBlocking\IpRuleRejected;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * IP Blocking (port-era, no legacy file): Settings > IP Blocking in the Classic UI. Admin only —
 * "ipblocking" is in no role's allowedurls. Every change goes through IpBlocker (validation +
 * lock-out guard); the Filament twin is App\Filament\Pages\IpBlocking.
 */
class IpblockingController extends PageController
{
    public function index(Request $request, IpBlocker $blocker, CountryLookup $countries)
    {
        $ip = (string) $request->ip();

        return view('pages.ipblocking', [
            'rules' => IpRule::query()->orderBy('type')->orderBy('value')->get(),
            'edit' => $request->filled('edit') ? IpRule::find((int) $request->input('edit')) : null,
            'attempts' => DB::table('tbl_ip_block_log')->orderByDesc('id')->limit(100)->get(),
            'myIp' => $ip,
            'myCountry' => $countries->country($ip),
            'myDecision' => $blocker->decide($ip),
            'failBlocks' => $blocker->failBlocks(),
            'provider' => CountryLookup::provider(),
            'enabled' => (bool) config('ipblocking.enabled', true),
        ]);
    }

    public function store(Request $request, IpBlocker $blocker)
    {
        $ip = (string) $request->ip();
        $userId = (int) ($request->user()->userid ?? 0);

        try {
            if ($request->has('saverule')) {
                $rule = $request->filled('id') ? IpRule::findOrFail((int) $request->input('id')) : null;
                $type = (string) $request->input('type');
                $saved = $blocker->save($rule, [
                    'action' => (string) $request->input('action'),
                    'type' => $type,
                    'value' => (string) $request->input($type === IpRule::TYPE_COUNTRY ? 'country' : 'value'),
                    'note' => (string) $request->input('note', ''),
                    'active' => $request->boolean('active', true),
                ], $ip, $userId);

                return redirect('/ipblocking')->with('ipblocking_ok', ($rule ? 'Rule updated: ' : 'Rule added: ').IpRule::ACTIONS[$saved->action].' '.$saved->label().'.');
            }

            if ($request->has('togglerule')) {
                $rule = $blocker->toggle(IpRule::findOrFail((int) $request->input('togglerule')), $ip);

                return redirect('/ipblocking')->with('ipblocking_ok', $rule->label().' is now '.($rule->active ? 'active' : 'inactive').'.');
            }

            if ($request->has('deleterule')) {
                $rule = IpRule::findOrFail((int) $request->input('deleterule'));
                $blocker->delete($rule, $ip);

                return redirect('/ipblocking')->with('ipblocking_ok', 'Rule deleted: '.$rule->label().'.');
            }

            if ($request->has('blockip')) {
                $saved = $blocker->save(null, [
                    'action' => IpRule::BLOCK,
                    'type' => IpRule::TYPE_IP,
                    'value' => (string) $request->input('blockip'),
                    'note' => 'Blocked from the attempts list',
                ], $ip, $userId);

                return redirect('/ipblocking')->with('ipblocking_ok', 'Rule added: Block '.$saved->label().'.');
            }

            if ($request->has('savesettings')) {
                $blocker->setFailBlocks($request->input('lookup_fail') === 'block');

                return redirect('/ipblocking')->with('ipblocking_ok', 'Settings saved.');
            }
        } catch (IpRuleRejected $e) {
            return back()->withInput()->with('ipblocking_error', $e->getMessage());
        }

        return back();
    }
}
