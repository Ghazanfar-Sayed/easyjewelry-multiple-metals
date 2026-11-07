<?php

namespace App\Services\Ai;

use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use ReflectionClass;
use Throwable;

/**
 * Builds the AI Assistant's knowledge graph (storage/app/private/ai/knowledge-graph.json), in the
 * node-link format of graphify-out/graph.json, from two sources:
 *
 *  - the DATABASE: every tbl_* table and column (information_schema) the Blocklist allows, and the
 *    joins between them — hand-written ones (resources/ai/schema-notes.php), ones found in the code
 *    ("a.col = b.col" with the aliases of the same file resolved) and ones the column names give
 *    away (party → tbl_party.id, foo_id → tbl_foo.id ...). The legacy schema has no foreign keys.
 *  - the SOFTWARE: every classic page (routes of the allowed.url group, with its sidebar place and
 *    label from layouts/app.blade.php), sidebar modal, Filament page and resource (navigation group
 *    and label), what each one does (the class docblock), the permission that opens it and the
 *    tables it reads; plus the business rules the App\Services classes document.
 *
 * Node types: table, column, page, modal, rule. Link relations: has_column, joins, uses_table.
 */
class KnowledgeGraphBuilder
{
    public const PATH = 'ai/knowledge-graph.json';

    /** @var array<int, array<string, mixed>> */
    private array $nodes = [];

    /** @var array<int, array<string, mixed>> */
    private array $links = [];

    /** @var array<string, array<string, array<string, mixed>>> table => column => info */
    private array $tables = [];

    public function build(): array
    {
        $this->nodes = [];
        $this->links = [];
        $this->tables = [];

        $this->schema();
        $this->software();

        $graph = [
            'directed' => true,
            'multigraph' => false,
            'graph' => [
                'name' => 'ej-ai-knowledge',
                'built_at' => now()->format('Y-m-d H:i:s'),
                'conventions' => (array) (self::notes()['conventions'] ?? []),
            ],
            'nodes' => $this->nodes,
            'links' => $this->links,
        ];

        Storage::disk('local')->put(self::PATH, json_encode($graph, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        KnowledgeGraph::forget();

        return $graph;
    }

    /** @return array<string, mixed> */
    public static function notes(): array
    {
        static $notes = null;

        return $notes ??= (array) require resource_path('ai/schema-notes.php');
    }

    // ---------------------------------------------------------------- database

    private function schema(): void
    {
        $blocked = Blocklist::make();
        $notes = self::notes();
        $descriptions = (array) ($notes['tables'] ?? []);
        $columnNotes = (array) ($notes['columns'] ?? []);

        $rows = DB::select("SELECT c.TABLE_NAME AS t, c.COLUMN_NAME AS c, c.COLUMN_TYPE AS ty, c.COLUMN_KEY AS k, x.TABLE_ROWS AS r
            FROM information_schema.COLUMNS c
            JOIN information_schema.TABLES x ON x.TABLE_SCHEMA = c.TABLE_SCHEMA AND x.TABLE_NAME = c.TABLE_NAME
            WHERE c.TABLE_SCHEMA = DATABASE() AND x.TABLE_TYPE = 'BASE TABLE'
            ORDER BY c.TABLE_NAME, c.ORDINAL_POSITION");

        $rowCounts = [];
        foreach ($rows as $row) {
            $table = strtolower((string) $row->t);
            $column = strtolower((string) $row->c);
            // config blocks are left out for good; Settings blocks are filtered when the graph is read
            if ($blocked->tableBlocked($table) || in_array($column, (array) config('ai.blocked.columns'), true)
                || in_array($column, (array) (config('ai.blocked.table_columns')[$table] ?? []), true)) {
                continue;
            }
            $this->tables[$table][$column] = ['type' => (string) $row->ty, 'key' => (string) $row->k];
            $rowCounts[$table] = (int) $row->r;
        }

        foreach ($this->tables as $table => $columns) {
            $this->nodes[] = [
                'id' => $table,
                'type' => 'table',
                'label' => $table,
                'description' => (string) ($descriptions[$table] ?? ''),
                'rows' => $rowCounts[$table] ?? 0,
            ];
            foreach ($columns as $column => $info) {
                $this->nodes[] = [
                    'id' => $table.'.'.$column,
                    'type' => 'column',
                    'table' => $table,
                    'label' => $column,
                    'data_type' => $info['type'],
                    'key' => $info['key'],
                    'note' => (string) ($columnNotes[$table.'.'.$column] ?? ''),
                ];
                $this->links[] = ['source' => $table, 'target' => $table.'.'.$column, 'relation' => 'has_column'];
            }
        }

        $joins = [];
        $add = function (string $from, string $to, string $confidence, int $weight = 1) use (&$joins): void {
            [$ft, $fc] = array_pad(explode('.', strtolower($from), 2), 2, '');
            [$tt, $tc] = array_pad(explode('.', strtolower($to), 2), 2, '');
            if (! isset($this->tables[$ft][$fc], $this->tables[$tt][$tc]) || $ft === $tt) {
                return;
            }
            // one link per column pair, written from the referencing column to the key
            if ($tc !== 'id' && $fc === 'id') {
                [$ft, $fc, $tt, $tc] = [$tt, $tc, $ft, $fc];
            }
            $key = "$ft.$fc>$tt.$tc";
            $rank = ['inferred' => 1, 'code' => 2, 'curated' => 3];
            if (isset($joins[$key])) {
                $joins[$key]['weight'] += $weight;
                if ($rank[$confidence] > $rank[$joins[$key]['confidence']]) {
                    $joins[$key]['confidence'] = $confidence;
                }

                return;
            }
            $joins[$key] = ['source' => "$ft.$fc", 'target' => "$tt.$tc", 'relation' => 'joins', 'confidence' => $confidence, 'weight' => $weight];
        };

        foreach ((array) ($notes['joins'] ?? []) as [$from, $to]) {
            $add($from, $to, 'curated', 5);
        }
        foreach ($this->codeJoins() as [$from, $to, $count]) {
            $add($from, $to, 'code', $count);
        }
        foreach ($this->inferredJoins() as [$from, $to]) {
            $add($from, $to, 'inferred');
        }

        foreach ($joins as $join) {
            $this->links[] = $join;
        }
    }

    /** Column-name guesses for the relationships nobody wrote down. */
    private function inferredJoins(): array
    {
        $direct = [
            'party' => 'tbl_party', 'to_party' => 'tbl_party', 'from_party' => 'tbl_party', 'opening_from_party' => 'tbl_party',
            'branch' => 'tbl_branch', 'from_branch' => 'tbl_branch', 'to_branch' => 'tbl_branch',
            'currency' => 'tbl_currency', 'item_id' => 'tbl_item', 'location' => 'tbl_location',
            'creator' => 'tbl_user', 'editor' => 'tbl_user', 'purchaser' => 'tbl_user', 'posted_by' => 'tbl_user',
            'opening_editor' => 'tbl_user', 'bank' => 'tbl_account', 'bank_account' => 'tbl_account',
        ];

        $out = [];
        foreach ($this->tables as $table => $columns) {
            foreach (array_keys($columns) as $column) {
                $target = $direct[$column] ?? null;
                if ($target === null && str_ends_with($column, '_id')) {
                    $target = 'tbl_'.substr($column, 0, -3);
                }
                if ($target !== null && $target !== $table && isset($this->tables[$target])) {
                    $key = isset($this->tables[$target]['id']) ? 'id' : (isset($this->tables[$target]['userid']) ? 'userid' : null);
                    if ($key !== null) {
                        $out[] = ["$table.$column", "$target.$key"];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * "x.col = y.col" in the PHP code, x / y resolved through the "tbl_name alias" / "tbl_name as
     * alias" definitions of the same file (an alias defined for two tables there is skipped).
     *
     * @return array<int, array{0: string, 1: string, 2: int}>
     */
    private function codeJoins(): array
    {
        $counts = [];
        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            if (! str_contains($code, 'tbl_')) {
                continue;
            }

            $aliases = [];
            if (preg_match_all('/\b(tbl_\w+)`?\s+(?:as\s+)?`?([a-z]\w{0,20})\b/i', $code, $m, PREG_SET_ORDER)) {
                foreach ($m as [, $table, $alias]) {
                    $alias = strtolower($alias);
                    if (in_array($alias, ['as', 'on', 'where', 'join', 'left', 'inner', 'set', 'group', 'order', 'and', 'limit', 'union', 'from', 'select', 'using'], true)) {
                        continue;
                    }
                    $table = strtolower($table);
                    $aliases[$alias] = isset($aliases[$alias]) && $aliases[$alias] !== $table ? false : $table;
                }
            }

            if (! preg_match_all('/\b(\w+)\.`?(\w+)`?[\'"]?\s*(?:,\s*[\'"]=[\'"]\s*,|=)\s*[\'"]?`?(\w+)`?\.`?(\w+)\b/', $code, $m, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as [, $a, $ac, $b, $bc]) {
                $ta = $this->resolveTable(strtolower($a), $aliases);
                $tb = $this->resolveTable(strtolower($b), $aliases);
                if ($ta === null || $tb === null || $ta === $tb) {
                    continue;
                }
                $key = $ta.'.'.strtolower($ac).'|'.$tb.'.'.strtolower($bc);
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        $out = [];
        foreach ($counts as $key => $count) {
            [$from, $to] = explode('|', $key);
            $out[] = [$from, $to, $count];
        }

        return $out;
    }

    private function resolveTable(string $name, array $aliases): ?string
    {
        if (isset($this->tables[$name])) {
            return $name;
        }
        $table = $aliases[$name] ?? null;

        return is_string($table) && isset($this->tables[$table]) ? $table : null;
    }

    // ---------------------------------------------------------------- software

    private function software(): void
    {
        $sidebar = $this->sidebar();
        $claimed = Permissions::claimedPages();

        // classic pages: the GET routes of the allowed.url group
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();
            if (! $name || ! in_array('GET', $route->methods(), true) || ! in_array('allowed.url', $route->gatherMiddleware(), true)) {
                continue;
            }
            $controller = $route->getControllerClass();
            $doc = $controller ? $this->docOf($controller) : '';
            $files = array_filter([$controller ? $this->fileOf($controller) : null, resource_path('views/pages/'.$name.'.blade.php')]);

            $this->addPage([
                'id' => 'classic:'.$name,
                'type' => 'page',
                'ui' => 'classic',
                'label' => $sidebar['pages'][$name]['label'] ?? $this->humanise($name),
                'menu' => $sidebar['pages'][$name]['menu'] ?? '',
                'url' => '/'.$name,
                'description' => $doc,
                'permission' => $claimed[$name] ?? Permissions::PAGE_PREFIX.$name,
                'access' => ['allows', $name],
            ], $files);
        }

        // sidebar buttons that open a form in a modal ("Add Party", "Add Item" ...)
        foreach ($sidebar['modals'] as $modalId => $info) {
            $permission = null;
            foreach (Permissions::MODALS as [$elementId, $perm]) {
                if ($elementId === $modalId) {
                    $permission = $perm;
                    break;
                }
            }
            $this->nodes[] = [
                'id' => 'modal:'.$modalId,
                'type' => 'modal',
                'ui' => 'classic',
                'label' => $info['label'],
                'menu' => $info['menu'],
                'url' => '',
                'description' => 'Opens the "'.$info['label'].'" form in a pop-up window from the sidebar ('.$info['menu'].').',
                'permission' => $permission ?? '',
                'access' => $permission ? ['can', $permission] : ['any'],
            ];
        }

        $this->filament();
        $this->rules();
    }

    private function filament(): void
    {
        try {
            $panel = Filament::getPanel('admin');
            Filament::setCurrentPanel($panel);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        foreach ($panel->getPages() as $class) {
            try {
                $label = (string) ($class::getNavigationLabel() ?: $this->humanise(class_basename($class)));
                $group = (string) ($class::getNavigationGroup() ?? '');
                $url = $this->relativeUrl(fn () => $class::getUrl());
            } catch (Throwable) {
                continue;
            }
            $this->addPage([
                'id' => 'filament:'.$class,
                'type' => 'page',
                'ui' => 'filament',
                'label' => $label,
                'menu' => trim('Panel > '.$group, ' >'),
                'url' => $url,
                'description' => $this->docOf($class),
                'permission' => '',
                'access' => ['page', $class],
            ], [$this->fileOf($class)]);
        }

        foreach ($panel->getResources() as $class) {
            try {
                $label = (string) ($class::getNavigationLabel() ?: $class::getPluralModelLabel());
                $group = (string) ($class::getNavigationGroup() ?? '');
                $url = $this->relativeUrl(fn () => $class::getUrl('index'));
                $table = strtolower((new ($class::getModel()))->getTable());
            } catch (Throwable) {
                continue;
            }
            // a resource keeps its form / table / pages next to it (Resources/Invoices/{Schemas,Tables,Pages})
            $files = [$this->fileOf($class)];
            foreach (['Schemas', 'Tables', 'Pages'] as $sub) {
                foreach (glob(dirname((string) $this->fileOf($class)).'/'.$sub.'/*.php') ?: [] as $f) {
                    $files[] = $f;
                }
            }

            $id = 'filament:'.$class;
            $this->addPage([
                'id' => $id,
                'type' => 'page',
                'ui' => 'filament',
                'label' => $label,
                'menu' => trim('Panel > '.$group, ' >'),
                'url' => $url,
                'description' => $this->docOf($class) ?: 'List, create and edit '.$label.'.',
                'permission' => '',
                'access' => ['resource', $class],
            ], array_filter($files));
            if (isset($this->tables[$table])) {
                $this->links[] = ['source' => $id, 'target' => $table, 'relation' => 'uses_table'];
            }

            // its "New ..." screen, so "/go create invoice" and "how do I make a bill" can land on the form
            try {
                if (! $class::hasPage('create')) {
                    continue;
                }
                $single = (string) $class::getModelLabel();
                $createUrl = $this->relativeUrl(fn () => $class::getUrl('create'));
            } catch (Throwable) {
                continue;
            }
            $this->nodes[] = [
                'id' => $id.':create',
                'type' => 'page',
                'ui' => 'filament',
                'label' => 'Create '.$single,
                'menu' => trim('Panel > '.$group.' > '.$label, ' >'),
                'url' => $createUrl,
                'description' => 'The form for a new '.$single.' ('.$label.' > New).',
                'permission' => '',
                'access' => ['resource-create', $class],
            ];
            if (isset($this->tables[$table])) {
                $this->links[] = ['source' => $id.':create', 'target' => $table, 'relation' => 'uses_table'];
            }
        }
    }

    /** The business rules the App\Services classes document (P&L, FIFO, VAT, metal ledger ...). */
    private function rules(): void
    {
        foreach (File::files(app_path('Services')) as $file) {
            $class = 'App\\Services\\'.$file->getFilenameWithoutExtension();
            if (! class_exists($class)) {
                continue;
            }
            $doc = $this->docOf($class, 1500);
            if (mb_strlen($doc) < 120) {
                continue;
            }
            $this->nodes[] = [
                'id' => 'rule:'.class_basename($class),
                'type' => 'rule',
                'ui' => '',
                'label' => $this->humanise(preg_replace('/Service$/', '', class_basename($class)) ?? ''),
                'menu' => '',
                'url' => '',
                'description' => $doc,
                'permission' => '',
                'access' => ['any'],
            ];
        }
    }

    /** @param  array<string|null>  $files */
    private function addPage(array $node, array $files): void
    {
        $this->nodes[] = $node;

        $used = [];
        foreach ($files as $file) {
            if ($file && is_file($file) && preg_match_all('/\btbl_\w+/', (string) file_get_contents($file), $m)) {
                foreach ($m[0] as $table) {
                    $table = strtolower($table);
                    if (isset($this->tables[$table])) {
                        $used[$table] = true;
                    }
                }
            }
        }
        foreach (array_keys($used) as $table) {
            $this->links[] = ['source' => $node['id'], 'target' => $table, 'relation' => 'uses_table'];
        }
    }

    /**
     * Where each classic page sits in the sidebar of layouts/app.blade.php and the label it shows,
     * plus the modal buttons. A small stack parser: a "<p>Label<i class="right fas fa-angle-left">"
     * line opens a group, "</ul>" closes it, "nav-header" lines are the section headings.
     *
     * @return array{pages: array<string, array{label: string, menu: string}>, modals: array<string, array{label: string, menu: string}>}
     */
    private function sidebar(): array
    {
        $file = resource_path('views/layouts/app.blade.php');
        $pages = [];
        $modals = [];
        if (! is_file($file)) {
            return ['pages' => $pages, 'modals' => $modals];
        }

        $section = '';
        $stack = [];
        $pendingGroup = null;
        $pendingPage = null;
        $pendingModal = null;
        $inSidebar = false;

        foreach (file($file) as $line) {
            if (str_contains($line, 'nav-sidebar')) {
                $inSidebar = true;
            }
            if (! $inSidebar) {
                continue;
            }
            if (preg_match('/class="nav-header[^"]*"[^>]*>\s*([^<]+)</', $line, $m)) {
                $section = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
                $stack = [];

                continue;
            }
            if (preg_match('/<p>\s*([^<]+?)\s*<i class="right fas fa-angle-left/', $line, $m)) {
                $pendingGroup = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
            }
            if (str_contains($line, 'nav-treeview') && $pendingGroup !== null) {
                $stack[] = $pendingGroup;
                $pendingGroup = null;
            }
            if (str_contains($line, '</ul>')) {
                array_pop($stack);
            }
            if (preg_match("/href=\"\{\{\s*url\('\/([a-z0-9]+)/i", $line, $m)) {
                $pendingPage = strtolower($m[1]);
            }
            if (preg_match('/data-target="#(\w+)"/', $line, $m)) {
                $pendingModal = $m[1];
            }
            if (preg_match('/<p>\s*([^<]+?)\s*<\/p>/', $line, $m)) {
                $menu = implode(' > ', array_filter(['Classic', $section, ...$stack]));
                $label = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5));
                if ($pendingPage !== null && ! isset($pages[$pendingPage])) {
                    $pages[$pendingPage] = ['label' => $label, 'menu' => $menu];
                } elseif ($pendingModal !== null && ! isset($modals[$pendingModal])) {
                    $modals[$pendingModal] = ['label' => $label, 'menu' => $menu];
                }
                $pendingPage = null;
                $pendingModal = null;
            }
        }

        return ['pages' => $pages, 'modals' => $modals];
    }

    private function docOf(string $class, int $max = 700): string
    {
        try {
            $doc = (string) (new ReflectionClass($class))->getDocComment();
        } catch (Throwable) {
            return '';
        }

        $lines = [];
        foreach (preg_split('/\R/', $doc) ?: [] as $line) {
            $line = trim(preg_replace('#^\s*/?\*+/?#', '', $line) ?? '');
            if (str_starts_with($line, '@')) {
                break;
            }
            $lines[] = $line;
        }
        $text = trim(preg_replace('/\s+/', ' ', implode(' ', $lines)) ?? '');
        $text = trim(str_replace(['**', '`', '*/'], '', $text));
        // porting notes mean nothing to a user: "Port of x.php — " / "Filament replacement for x.php (...)"
        $text = preg_replace('/^(Port of|Filament replacement for)\s+\S+\.php\s*(\([^)]*\))?\s*[—:-]?\s*/u', '', $text) ?? $text;

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1).'…' : $text;
    }

    private function fileOf(string $class): ?string
    {
        try {
            return (string) (new ReflectionClass($class))->getFileName();
        } catch (Throwable) {
            return null;
        }
    }

    private function relativeUrl(callable $url): string
    {
        $value = (string) $url();
        $path = parse_url($value, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : $value;
    }

    private function humanise(string $name): string
    {
        return ucfirst(trim(preg_replace('/(?<!^)[A-Z]/', ' $0', $name) ?? $name));
    }
}
