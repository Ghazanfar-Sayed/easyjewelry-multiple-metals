<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\ResultStore;
use App\Services\Ai\SqlGuard;

/** Read-only SQL (SqlGuard), saved as a result the model sees a preview of. */
class QueryDatabase extends Tool
{
    public function name(): string
    {
        return 'query_database';
    }

    public function description(): string
    {
        return 'Run ONE read-only MySQL SELECT (or WITH ... SELECT) on the company database. Name the columns (no SELECT *), no comments. Blocked tables / columns are refused. The full result is saved as a result id (r1, r2 ...); you see the row count, numeric totals and the first rows. Aggregate in SQL (SUM / COUNT / GROUP BY) rather than fetching raw rows.';
    }

    protected function properties(): array
    {
        return [
            'sql' => ['type' => 'string'],
            'title' => ['type' => 'string', 'description' => 'short title of the result, e.g. "Top customers by sales 2026"'],
        ];
    }

    public function status(array $input): string
    {
        return 'Querying the database: '.mb_substr((string) ($input['title'] ?? ''), 0, 80).'…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $data = (new SqlGuard)->run((string) ($input['sql'] ?? ''), (int) config('ai.limits.max_rows'));
        $result = $context->results->put((string) ($input['title'] ?? 'Query'), 'sql', $data['columns'], $data['rows'], $data['truncated']);

        return ResultStore::preview($result);
    }
}
