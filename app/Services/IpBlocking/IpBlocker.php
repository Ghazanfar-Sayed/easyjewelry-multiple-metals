<?php

namespace App\Services\IpBlocking;

use App\Models\IpRule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * IP Blocking (port-era): decides whether a visitor's IP may open the site (App\Http\Middleware\EnsureIpAllowed),
 * and is the only way the Classic (/ipblocking) and Filament (Settings > IP Blocking) pages change rules.
 *
 * Decision order — the first step that applies wins, so IP / range rules beat country rules:
 *   1. switched off (IP_BLOCKING_ENABLED=false) or no active rules        -> allow
 *   2. loopback, or listed in IP_BLOCKING_BYPASS                           -> allow
 *   3. an IP / range Block rule matches                                    -> block
 *   4. an IP / range Allow rule matches                                    -> allow
 *   5. a private / reserved address (own network: has no country)         -> allow
 *   6. a country Block rule matches                                        -> block
 *   7. a country Allow rule matches                                        -> allow
 *   8. any Allow rule is active ("allow only" mode)                        -> block, otherwise allow
 * The country is looked up (CountryLookup) only when country rules exist and steps 1-5 did not decide;
 * when the lookup fails tbl_config.ip_lookup_fail_block chooses between refusing and letting in.
 */
class IpBlocker
{
    private const CACHE_KEY = 'ipblocking.rules';

    /** @var array<int, array{id:int, action:string, type:string, value:string}>|null */
    private ?array $rules = null;

    /** @var array<string, IpRange|null> */
    private array $ranges = [];

    public function __construct(private CountryLookup $countries) {}

    public function decide(string $ip): Decision
    {
        if (! config('ipblocking.enabled', true)) {
            return Decision::allow('IP blocking is switched off (IP_BLOCKING_ENABLED)');
        }

        return $this->evaluate($ip, $this->activeRules());
    }

    /**
     * @param  array<int, array{id:int, action:string, type:string, value:string}>  $rules  active rules
     */
    public function evaluate(string $ip, array $rules): Decision
    {
        if ($rules === []) {
            return Decision::allow('No active rules');
        }

        $ip = IpRange::canonical($ip);

        if (IpRange::isLoopback($ip)) {
            return Decision::allow('This server (loopback)');
        }

        foreach ((array) config('ipblocking.bypass', []) as $entry) {
            if ($this->parse((string) $entry)?->contains($ip)) {
                return Decision::allow('Listed in IP_BLOCKING_BYPASS');
            }
        }

        $byIp = array_filter($rules, fn ($r) => $r['type'] !== IpRule::TYPE_COUNTRY);
        foreach ([IpRule::BLOCK, IpRule::ALLOW] as $action) {
            foreach ($byIp as $rule) {
                if ($rule['action'] === $action && $this->parse($rule['value'])?->contains($ip)) {
                    return $action === IpRule::BLOCK
                        ? Decision::block('Blocked '.$this->describe($rule), $rule['id'])
                        : Decision::allow('Allowed '.$this->describe($rule), $rule['id']);
                }
            }
        }

        if (IpRange::isPrivate($ip)) {
            return Decision::allow('Private network address');
        }

        $byCountry = array_filter($rules, fn ($r) => $r['type'] === IpRule::TYPE_COUNTRY);
        $allowOnly = (bool) array_filter($rules, fn ($r) => $r['action'] === IpRule::ALLOW);
        $country = null;

        if ($byCountry !== []) {
            $country = $this->countries->country($ip);

            if ($country === null) {
                return $this->failBlocks()
                    ? Decision::block('Country lookup failed')
                    : Decision::allow('Country lookup failed (let in)');
            }

            foreach ([IpRule::BLOCK, IpRule::ALLOW] as $action) {
                foreach ($byCountry as $rule) {
                    if ($rule['action'] === $action && $rule['value'] === $country) {
                        return $action === IpRule::BLOCK
                            ? Decision::block('Blocked country '.Countries::name($country), $rule['id'], $country)
                            : Decision::allow('Allowed country '.Countries::name($country), $rule['id'], $country);
                    }
                }
            }
        }

        return $allowOnly
            ? Decision::block('Not in the allowed list', null, $country)
            : Decision::allow('No rule matched', null, $country);
    }

    /** @return array<int, array{id:int, action:string, type:string, value:string}> */
    public function activeRules(): array
    {
        return $this->rules ??= Cache::rememberForever(self::CACHE_KEY, fn () => IpRule::query()
            ->where('active', true)
            ->orderBy('id')
            ->get(['id', 'action', 'type', 'value'])
            ->map(fn (IpRule $r) => ['id' => (int) $r->id, 'action' => $r->action, 'type' => $r->type, 'value' => $r->value])
            ->all());
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->rules = null;
    }

    public function failBlocks(): bool
    {
        return (int) DB::table('tbl_config')->where('id', 1)->value('ip_lookup_fail_block') === 1;
    }

    public function setFailBlocks(bool $block): void
    {
        DB::table('tbl_config')->where('id', 1)->update(['ip_lookup_fail_block' => $block ? 1 : 0]);
    }

    /**
     * Add ($rule = null) or change a rule. Refused (IpRuleRejected) when the value is invalid, the
     * same rule already exists, or the new rule set would refuse $adminIp (the admin's own address).
     *
     * @param  array{action?:string, type?:string, value?:string, note?:string|null, active?:bool}  $input
     */
    public function save(?IpRule $rule, array $input, string $adminIp, int $userId = 0): IpRule
    {
        $action = (string) ($input['action'] ?? $rule?->action ?? '');
        $type = (string) ($input['type'] ?? $rule?->type ?? '');
        $value = array_key_exists('value', $input) ? (string) $input['value'] : (string) $rule?->value;

        if (! array_key_exists($action, IpRule::ACTIONS)) {
            throw new IpRuleRejected('Choose Block or Allow.');
        }
        if (! array_key_exists($type, IpRule::TYPES)) {
            throw new IpRuleRejected('Choose Single IP, IP range or Country.');
        }

        $value = $this->normalize($type, $value);

        $duplicate = IpRule::query()->where('type', $type)->where('value', $value)
            ->when($rule?->exists, fn ($q) => $q->whereKeyNot($rule->id))->first();
        if ($duplicate) {
            throw new IpRuleRejected('There is already a rule for '.$duplicate->label().' (#'.$duplicate->id.', '.IpRule::ACTIONS[$duplicate->action].').');
        }

        $rule ??= new IpRule(['created_by' => $userId, 'hits' => 0]);
        $rule->fill([
            'action' => $action,
            'type' => $type,
            'value' => $value,
            'note' => Str::limit(trim((string) ($input['note'] ?? $rule->note ?? '')), 250, ''),
            'active' => (bool) ($input['active'] ?? $rule->active ?? true),
        ]);

        try {
            $this->guardSelf($adminIp, $rule);
        } catch (IpRuleRejected $e) {
            if ($rule->exists) {
                $rule->refresh();
            }

            throw $e;
        }

        $rule->save();
        $this->forget();

        return $rule;
    }

    public function delete(IpRule $rule, string $adminIp): void
    {
        $this->guardSelf($adminIp, $rule, delete: true);

        $rule->delete();
        $this->forget();
    }

    public function toggle(IpRule $rule, string $adminIp): IpRule
    {
        return $this->save($rule, ['active' => ! $rule->active], $adminIp);
    }

    /** The value as stored: canonical address / range, upper-case country code. */
    public function normalize(string $type, string $value): string
    {
        $value = trim($value);

        if ($type === IpRule::TYPE_COUNTRY) {
            $code = strtoupper($value);
            if (! array_key_exists($code, Countries::ALL)) {
                throw new IpRuleRejected('Choose a country from the list.');
            }

            return $code;
        }

        if ($value === '') {
            throw new IpRuleRejected($type === IpRule::TYPE_IP ? 'Enter an IP address.' : 'Enter an IP range.');
        }

        if ($type === IpRule::TYPE_IP) {
            return IpRange::ip($value)?->normalized
                ?? throw new IpRuleRejected('"'.$value.'" is not a valid IPv4 or IPv6 address.');
        }

        if (! str_contains($value, '/') && ! str_contains($value, '-')) {
            throw new IpRuleRejected('Enter a range like 203.0.113.0/24 or 10.0.0.1-10.0.0.50 (use Single IP for one address).');
        }

        return IpRange::range($value)?->normalized
            ?? throw new IpRuleRejected('"'.$value.'" is not a valid range. Use CIDR (203.0.113.0/24) or start-end (10.0.0.1-10.0.0.50) with both ends of the same IP version, start first.');
    }

    /** Refuse the change when the rule set it leaves would keep $adminIp out. */
    private function guardSelf(string $adminIp, IpRule $changed, bool $delete = false): void
    {
        if (! config('ipblocking.enabled', true)) {
            return;
        }

        $rules = array_values(array_filter(
            $this->freshActiveRules(),
            fn ($r) => ! $changed->exists || $r['id'] !== (int) $changed->id,
        ));
        if (! $delete && $changed->active) {
            $rules[] = ['id' => (int) ($changed->id ?? 0), 'action' => $changed->action, 'type' => $changed->type, 'value' => $changed->value];
        }

        $decision = $this->evaluate($adminIp, $rules);
        if (! $decision->allowed) {
            throw new IpRuleRejected('Not saved: this would block your own IP address '.$adminIp
                .($decision->country ? ' ('.Countries::name($decision->country).')' : '').' — '.$decision->reason.'. '
                .'Add an Allow rule for your own IP first.');
        }
    }

    /** @return array<int, array{id:int, action:string, type:string, value:string}> */
    private function freshActiveRules(): array
    {
        $this->forget();

        return $this->activeRules();
    }

    /** Log a refused request and count the hit on the rule that refused it; never throws. */
    public function record(Request $request, Decision $decision): void
    {
        try {
            DB::table('tbl_ip_block_log')->insert([
                'ip' => (string) $request->ip(),
                'country' => (string) ($decision->country ?? ''),
                'rule_id' => $decision->ruleId,
                'reason' => Str::limit($decision->reason, 115, ''),
                'method' => Str::limit($request->method(), 8, ''),
                'path' => Str::limit('/'.ltrim($request->path(), '/'), 250, ''),
                'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
                'created_at' => now(),
            ]);

            if ($decision->ruleId) {
                DB::table('tbl_ip_rule')->where('id', $decision->ruleId)->update([
                    'hits' => DB::raw('hits + 1'),
                    'last_hit_at' => now(),
                ]);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Remove log rows older than config('ipblocking.log_days'). */
    public static function prune(): int
    {
        return DB::table('tbl_ip_block_log')
            ->where('created_at', '<', now()->subDays(max(1, (int) config('ipblocking.log_days', 90))))
            ->delete();
    }

    /** @param  array{type:string, value:string}  $rule */
    private function describe(array $rule): string
    {
        return ($rule['type'] === IpRule::TYPE_RANGE ? 'range ' : 'IP ').$rule['value'];
    }

    private function parse(string $value): ?IpRange
    {
        return array_key_exists($value, $this->ranges)
            ? $this->ranges[$value]
            : $this->ranges[$value] = IpRange::range($value);
    }
}
