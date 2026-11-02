<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\KnowledgeGraph;

/** Column types, meanings and joins of a few tables, from the knowledge graph. */
class DescribeTables extends Tool
{
    public function name(): string
    {
        return 'describe_tables';
    }

    public function description(): string
    {
        return 'Column types, code meanings and known joins of up to 8 tables, plus the join path between consecutive tables. Call it before writing SQL on tables whose columns or joins you are not sure of.';
    }

    protected function properties(): array
    {
        return [
            'tables' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'table names, e.g. ["tbl_invoice","tbl_party"]'],
        ];
    }

    public function status(array $input): string
    {
        return 'Reading the table structure…';
    }

    public function run(array $input, ToolContext $context): string
    {
        return KnowledgeGraph::describeTables(array_map('strval', (array) ($input['tables'] ?? [])));
    }
}
