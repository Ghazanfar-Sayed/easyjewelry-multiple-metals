<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\KnowledgeGraph;

/**
 * How the data is stored and related (the knowledge graph): structure only, never data. For
 * questions like "where is the salesman of an invoice kept?" or "how are bills linked to payments?".
 */
class DescribeTables extends Tool
{
    public function name(): string
    {
        return 'describe_tables';
    }

    public function description(): string
    {
        return 'Explain how data is stored: the columns, code meanings and links (joins) of up to 8 database tables, and how two tables are connected. Structure only, no records. Use it to answer questions about how the software keeps its data.';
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
