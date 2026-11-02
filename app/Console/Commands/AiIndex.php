<?php

namespace App\Console\Commands;

use App\Services\Ai\KnowledgeGraphBuilder;
use Illuminate\Console\Command;

/**
 * Rebuild the AI Assistant's knowledge graph (database schema + software map). The assistant builds
 * it on first use; run this after a migration, a new page or a change to resources/ai/schema-notes.php.
 */
class AiIndex extends Command
{
    protected $signature = 'ej:ai-index';

    protected $description = 'Rebuild the AI Assistant knowledge graph (tables, joins, pages, menus, rules)';

    public function handle(): int
    {
        $graph = (new KnowledgeGraphBuilder)->build();

        $count = fn (string $type) => count(array_filter($graph['nodes'], fn ($n) => $n['type'] === $type));
        $links = fn (string $relation) => count(array_filter($graph['links'], fn ($l) => $l['relation'] === $relation));

        $this->info('Knowledge graph written to storage/app/private/'.KnowledgeGraphBuilder::PATH);
        $this->table(['What', 'Count'], [
            ['Tables', $count('table')],
            ['Columns', $count('column')],
            ['Joins', $links('joins')],
            ['Pages', $count('page')],
            ['Sidebar forms', $count('modal')],
            ['Business rules', $count('rule')],
            ['Page → table links', $links('uses_table')],
        ]);

        return self::SUCCESS;
    }
}
