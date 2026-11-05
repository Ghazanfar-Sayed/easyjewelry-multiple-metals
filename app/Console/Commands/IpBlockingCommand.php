<?php

namespace App\Console\Commands;

use App\Models\IpRule;
use App\Services\IpBlocking\IpBlocker;
use Illuminate\Console\Command;

/**
 * IP Blocking from the server's shell, e.g. when the admin locked themselves out:
 *
 *   php artisan ej:ip-blocking list            the rules
 *   php artisan ej:ip-blocking off             deactivate every rule (they are kept)
 *   php artisan ej:ip-blocking remove 12       delete rule #12
 *   php artisan ej:ip-blocking check 1.2.3.4   what the rules decide for an IP
 *
 * No lock-out guard here: the shell is the way back in.
 */
class IpBlockingCommand extends Command
{
    protected $signature = 'ej:ip-blocking {do=list : list | off | remove | check} {arg? : the rule id (remove) or the IP (check)}';

    protected $description = 'List, switch off or remove IP Blocking rules, or check an IP against them';

    public function handle(IpBlocker $blocker): int
    {
        switch ($this->argument('do')) {
            case 'list':
                $rules = IpRule::query()->orderBy('id')->get();
                if ($rules->isEmpty()) {
                    $this->info('No rules.');

                    return self::SUCCESS;
                }
                $this->table(['#', 'Action', 'Type', 'Value', 'Active', 'Hits', 'Note'], $rules->map(fn (IpRule $r) => [
                    $r->id, IpRule::ACTIONS[$r->action] ?? $r->action, IpRule::TYPES[$r->type] ?? $r->type, $r->label(), $r->active ? 'yes' : 'no', $r->hits, $r->note,
                ])->all());

                return self::SUCCESS;

            case 'off':
                $count = IpRule::query()->where('active', true)->update(['active' => false, 'updated_at' => now()]);
                $blocker->forget();
                $this->info($count.' rule(s) deactivated. Everybody can open the site again; reactivate rules on the IP Blocking page.');

                return self::SUCCESS;

            case 'remove':
                $rule = IpRule::find((int) $this->argument('arg'));
                if (! $rule) {
                    $this->error('No rule #'.$this->argument('arg').'. See: php artisan ej:ip-blocking list');

                    return self::FAILURE;
                }
                $rule->delete();
                $blocker->forget();
                $this->info('Rule #'.$rule->id.' ('.$rule->label().') deleted.');

                return self::SUCCESS;

            case 'check':
                $ip = (string) $this->argument('arg');
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    $this->error('Give an IP address: php artisan ej:ip-blocking check 1.2.3.4');

                    return self::FAILURE;
                }
                $decision = $blocker->decide($ip);
                $this->line(($decision->allowed ? '<info>ALLOWED</info>' : '<error>BLOCKED</error>').' '.$ip.' — '.$decision->reason);

                return self::SUCCESS;
        }

        $this->error('Unknown action. Use list, off, remove {id} or check {ip}.');

        return self::FAILURE;
    }
}
