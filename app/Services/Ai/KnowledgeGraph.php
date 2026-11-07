<?php

namespace App\Services\Ai;

use App\Support\LegacyAccess;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Reads the knowledge graph KnowledgeGraphBuilder writes (built on first use when missing) and
 * answers the agent's questions about it, with the Blocklist of the moment applied:
 *
 *  - tableIndex(): one line per table with its columns, for the cached system prompt
 *  - describeTables(): column types, meanings and joins of a few tables, plus the join path between them
 *  - searchGuide(): the pages, sidebar forms and business rules that match a "how do I ..." question,
 *    limited to what the current user may open
 */
class KnowledgeGraph
{
    private static ?array $graph = null;

    public static function load(): array
    {
        if (self::$graph !== null) {
            return self::$graph;
        }

        $disk = Storage::disk('local');
        $graph = $disk->exists(KnowledgeGraphBuilder::PATH)
            ? json_decode((string) $disk->get(KnowledgeGraphBuilder::PATH), true)
            : null;

        return self::$graph = is_array($graph) ? $graph : (new KnowledgeGraphBuilder)->build();
    }

    public static function forget(): void
    {
        self::$graph = null;
    }

    public static function builtAt(): ?string
    {
        return self::load()['graph']['built_at'] ?? null;
    }

    /** @return array<string> */
    public static function conventions(): array
    {
        return (array) (self::load()['graph']['conventions'] ?? []);
    }

    /**
     * @return array<string, array{description: string, rows: int, columns: array<string, array<string, string>>}>
     */
    public static function tables(): array
    {
        $blocked = Blocklist::make();
        $tables = [];

        foreach (self::load()['nodes'] ?? [] as $node) {
            if (($node['type'] ?? '') === 'table' && ! $blocked->tableBlocked($node['id'])) {
                $tables[$node['id']] = ['description' => (string) $node['description'], 'rows' => (int) $node['rows'], 'columns' => []];
            }
        }
        foreach (self::load()['nodes'] ?? [] as $node) {
            if (($node['type'] ?? '') === 'column' && isset($tables[$node['table']]) && ! $blocked->columnBlocked($node['table'], $node['label'])) {
                $tables[$node['table']]['columns'][$node['label']] = [
                    'type' => (string) $node['data_type'],
                    'key' => (string) $node['key'],
                    'note' => (string) $node['note'],
                ];
            }
        }

        return $tables;
    }

    /** @return array<int, array{from: string, to: string, confidence: string, weight: int}> joins between allowed columns */
    public static function joins(): array
    {
        $tables = self::tables();
        $out = [];
        foreach (self::load()['links'] ?? [] as $link) {
            if (($link['relation'] ?? '') !== 'joins') {
                continue;
            }
            [$ft, $fc] = explode('.', $link['source'], 2);
            [$tt, $tc] = explode('.', $link['target'], 2);
            if (isset($tables[$ft]['columns'][$fc], $tables[$tt]['columns'][$tc])) {
                $out[] = ['from' => $link['source'], 'to' => $link['target'], 'confidence' => (string) $link['confidence'], 'weight' => (int) $link['weight']];
            }
        }

        return $out;
    }

    /** One line per table — the part of the system prompt that lets the agent write SQL without a lookup. */
    public static function tableIndex(): string
    {
        $lines = [];
        foreach (self::tables() as $table => $info) {
            $lines[] = $table.' (~'.$info['rows'].' rows)'.($info['description'] !== '' ? ' — '.$info['description'] : '')
                .' ['.implode(',', array_keys($info['columns'])).']';
        }

        return implode("\n", $lines);
    }

    /** @param  array<string>  $names */
    public static function describeTables(array $names): string
    {
        $tables = self::tables();
        $joins = self::joins();
        $out = [];
        $found = [];

        foreach (array_slice(array_unique(array_map('strtolower', $names)), 0, 8) as $name) {
            if (! isset($tables[$name])) {
                $out[] = "$name: not available (unknown or blocked).";

                continue;
            }
            $found[] = $name;
            $info = $tables[$name];
            $cols = [];
            foreach ($info['columns'] as $column => $c) {
                $cols[] = $column.' '.$c['type'].($c['key'] === 'PRI' ? ' PK' : '').($c['note'] !== '' ? ' ('.$c['note'].')' : '');
            }
            $rel = [];
            foreach ($joins as $j) {
                if (str_starts_with($j['from'], $name.'.') || str_starts_with($j['to'], $name.'.')) {
                    $rel[] = $j['from'].' = '.$j['to'].($j['confidence'] === 'inferred' ? ' (guessed)' : '');
                }
            }
            $out[] = "## $name — {$info['description']}\ncolumns: ".implode('; ', $cols)
                ."\njoins: ".($rel !== [] ? implode('; ', array_slice($rel, 0, 25)) : 'none known');
        }

        for ($i = 1; $i < count($found); $i++) {
            $path = self::joinPath($found[$i - 1], $found[$i]);
            $out[] = "path {$found[$i - 1]} → {$found[$i]}: ".($path !== null ? ($path === [] ? 'same table' : implode(' AND ', $path)) : 'no known join');
        }

        return implode("\n\n", $out);
    }

    /**
     * Shortest chain of joins from one table to another (breadth first over the join links,
     * curated / code joins preferred by visiting them first).
     *
     * @return array<string>|null the "a.col = b.col" conditions, null when there is none
     */
    public static function joinPath(string $from, string $to): ?array
    {
        if ($from === $to) {
            return [];
        }

        $edges = [];
        $joins = self::joins();
        usort($joins, fn ($a, $b) => ($a['confidence'] === 'inferred') <=> ($b['confidence'] === 'inferred') ?: $b['weight'] <=> $a['weight']);
        foreach ($joins as $j) {
            $ft = explode('.', $j['from'])[0];
            $tt = explode('.', $j['to'])[0];
            $edges[$ft][] = [$tt, $j['from'].' = '.$j['to']];
            $edges[$tt][] = [$ft, $j['from'].' = '.$j['to']];
        }

        $queue = [[$from, []]];
        $seen = [$from => true];
        while ($queue !== []) {
            [$table, $path] = array_shift($queue);
            foreach ($edges[$table] ?? [] as [$next, $condition]) {
                if (isset($seen[$next])) {
                    continue;
                }
                $nextPath = [...$path, $condition];
                if ($next === $to) {
                    return $nextPath;
                }
                if (count($nextPath) < 4) {
                    $seen[$next] = true;
                    $queue[] = [$next, $nextPath];
                }
            }
        }

        return null;
    }

    /**
     * The pages / forms / rules of the software that best match $query, only those the current
     * user may open (rules are open to all).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchGuide(string $query, int $limit = 6): array
    {
        $words = self::words($query);
        if ($words === []) {
            return [];
        }

        $tablesOf = [];
        foreach (self::load()['links'] ?? [] as $link) {
            if (($link['relation'] ?? '') === 'uses_table') {
                $tablesOf[$link['source']][] = $link['target'];
            }
        }

        $scored = [];
        foreach (self::load()['nodes'] ?? [] as $node) {
            if (! in_array($node['type'] ?? '', ['page', 'modal', 'rule'], true)) {
                continue;
            }
            $label = mb_strtolower((string) $node['label']);
            $menu = mb_strtolower((string) $node['menu']);
            $text = mb_strtolower((string) $node['description'].' '.$node['url'].' '.implode(' ', $tablesOf[$node['id']] ?? []));

            $score = 0;
            foreach ($words as $word) {
                $score += (str_contains($label, $word) ? 6 : 0)
                    + (str_contains($menu, $word) ? 2 : 0)
                    + min(3, substr_count($text, $word));
            }
            if ($score > 0) {
                // a classic page nobody linked from the sidebar is usually an inner page (edit / view one)
                $scored[] = [$score + ($node['menu'] !== '' ? 1 : 0), $node];
            }
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);

        $out = [];
        foreach ($scored as [, $node]) {
            if (! self::mayOpen((array) ($node['access'] ?? ['any']))) {
                continue;
            }
            $out[] = [
                'type' => $node['type'],
                'title' => $node['label'],
                'ui' => $node['ui'] === 'classic' ? 'Classic' : ($node['ui'] === 'filament' ? 'Panel (/admin)' : ''),
                'menu' => $node['menu'],
                'url' => $node['url'],
                'what_it_does' => $node['description'],
                'tables' => array_slice($tablesOf[$node['id']] ?? [], 0, 8),
            ];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    /**
     * The "/go" command of the chat: pages of one UI ('classic' | 'filament') the user may open whose
     * name, menu or address matches every word of $query, best first. Classic pages count only when
     * the sidebar links them (the others need a document id); addresses with a {placeholder} never.
     *
     * In the classic UI the sidebar's pop-up forms ("Add Party" ...) count too: they come back with
     * 'modal' (the element id to open) instead of a url.
     *
     * @return array<int, array{title: string, menu: string, url: string, modal: string, score: int}>
     */
    public static function findPages(string $query, string $ui, int $limit = 6): array
    {
        // "/go to the create invoice" = "/go create invoice"
        $query = (string) preg_replace('/^\s*(go\s+)?(to\s+)?(the\s+|open\s+)?/i', '', $query);
        $groups = self::wordGroups($query);
        if ($groups === []) {
            return [];
        }
        $phrase = mb_strtolower(trim($query));

        $scored = [];
        foreach (self::load()['nodes'] ?? [] as $node) {
            $modal = ($node['type'] ?? '') === 'modal' && $ui === 'classic' ? substr((string) $node['id'], strlen('modal:')) : '';
            if ($modal === '' && (($node['type'] ?? '') !== 'page' || ($node['ui'] ?? '') !== $ui || (string) $node['url'] === ''
                || str_contains((string) $node['url'], '{') || ($ui === 'classic' && (string) $node['menu'] === ''))) {
                continue;
            }
            $label = mb_strtolower((string) $node['label']);
            $menu = mb_strtolower((string) $node['menu']);
            $url = mb_strtolower((string) $node['url']);

            $score = 0;
            foreach ($groups as $variants) {
                $best = 0;
                foreach ($variants as $i => $word) {
                    // the word as typed outranks its synonyms
                    $weight = $i === 0 ? 1.0 : 0.8;
                    $best = max($best, (int) round($weight * (str_contains($label, $word) ? 10 : (str_contains($url, $word) ? 4 : (str_contains($menu, $word) ? 3 : 0)))));
                }
                if ($best === 0) {
                    continue 2; // every word must match something
                }
                $score += $best;
            }
            if ($label === $phrase) {
                $score += 20;
            } elseif (str_starts_with($label, $phrase)) {
                $score += 8;
            }
            // shorter names are the more general pages ("Create Invoice" before "Create Invoice Wholesale")
            $score -= (int) floor(mb_strlen($label) / 25);
            // audit logs and drill-down pages only when asked for
            foreach (['audit', 'detail'] as $aside) {
                if (str_contains($label, $aside) && ! str_contains($phrase, $aside)) {
                    $score -= 5;
                }
            }
            $node['modal'] = $modal;
            $scored[] = [$score, $node];
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0] ?: strcmp((string) $a[1]['label'], (string) $b[1]['label']));

        $out = [];
        foreach ($scored as [$score, $node]) {
            if (! self::mayOpen((array) ($node['access'] ?? ['any']))) {
                continue;
            }
            $out[] = ['title' => (string) $node['label'], 'menu' => (string) $node['menu'], 'url' => (string) $node['url'], 'modal' => (string) $node['modal'], 'score' => $score];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    private static function mayOpen(array $access): bool
    {
        try {
            return match ($access[0] ?? 'any') {
                'allows' => LegacyAccess::allows((string) $access[1]),
                'can' => LegacyAccess::can((string) $access[1]),
                'page', 'resource' => class_exists($access[1]) && (bool) $access[1]::canAccess(),
                'resource-create' => class_exists($access[1]) && (bool) $access[1]::canAccess() && (bool) $access[1]::canCreate(),
                default => true,
            };
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array<string> */
    private static function words(string $query): array
    {
        return array_values(array_unique(array_merge(...array_values(self::wordGroups($query)) ?: [[]])));
    }

    /**
     * Each meaningful word of $query with its synonyms (the word itself first).
     *
     * @return array<int, array<int, string>>
     */
    private static function wordGroups(string $query): array
    {
        static $stop = ['the', 'and', 'how', 'can', 'what', 'where', 'which', 'for', 'with', 'from', 'into', 'this', 'that', 'does', 'do', 'want', 'need', 'make', 'use', 'using', 'show', 'about', 'page', 'there', 'are', 'you', 'please', 'should', 'would', 'when', 'why', 'who', 'all', 'any', 'one'];

        // the words people use => the words the software uses
        static $synonyms = [
            'customer' => ['party'], 'supplier' => ['party'], 'client' => ['party'], 'vendor' => ['party'],
            'gold' => ['metal'], 'silver' => ['metal'], 'sale' => ['invoice', 'sales'], 'sell' => ['invoice', 'sales'],
            'purchase' => ['bill'], 'buy' => ['bill'], 'receipt' => ['receive', 'transaction'], 'payment' => ['pay', 'transaction'],
            'expense' => ['cheque', 'expense'], 'stock' => ['barcode', 'stock', 'item'], 'product' => ['item'],
            'refund' => ['return'], 'create' => ['add', 'enter', 'create'], 'new' => ['add', 'enter', 'create'],
            'add' => ['add', 'enter', 'create'], 'record' => ['enter'], 'edit' => ['edit'], 'change' => ['edit'],
            'user' => ['user'], 'permission' => ['role'], 'profit' => ['profit'], 'tax' => ['vat'],
        ];

        $words = preg_split('/[^\p{L}\p{N}_]+/u', mb_strtolower($query)) ?: [];
        $out = [];
        foreach ($words as $word) {
            if (mb_strlen($word) < 3 || in_array($word, $stop, true)) {
                continue;
            }
            // crude singular so "invoices" finds "invoice"
            $word = mb_strlen($word) > 4 && str_ends_with($word, 's') ? mb_substr($word, 0, -1) : $word;
            $out[$word] = array_values(array_unique([$word, ...($synonyms[$word] ?? [])]));
        }

        return array_values($out);
    }
}
