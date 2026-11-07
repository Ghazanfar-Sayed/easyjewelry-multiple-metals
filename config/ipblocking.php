<?php

/*
 * IP Blocking (port-era, App\Services\IpBlocking\IpBlocker): the admin's rules live in tbl_ip_rule,
 * the "when the country lookup fails" choice in tbl_config.ip_lookup_fail_block. Only the
 * emergency switches and the lookup service are configured here.
 */
return [

    // Kill switch: false lets every visitor in whatever the rules say (locked yourself out? set it in .env).
    'enabled' => env('IP_BLOCKING_ENABLED', true),

    // Always let these in (IPs, CIDR ranges or start-end ranges, comma separated).
    'bypass' => array_values(array_filter(array_map('trim', explode(',', (string) env('IP_BLOCKING_BYPASS', ''))))),

    // Paths that are never checked (Shopify webhooks are signed; /up is the health check).
    'except' => ['webhooks/*', 'up'],

    // Country lookup: IPinfo Lite (free token from ipinfo.io, commercial use allowed). Without a
    // token country.is is used (no key). Each IP's country is cached for cache_days.
    'ipinfo_token' => env('IPINFO_TOKEN'),
    'cache_days' => (int) env('IP_COUNTRY_CACHE_DAYS', 7),
    'timeout' => (float) env('IP_COUNTRY_TIMEOUT', 2),

    // Blocked attempts older than this are pruned daily.
    'log_days' => (int) env('IP_BLOCK_LOG_DAYS', 90),
];
