<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\AiReports;
use RuntimeException;

/** Turn saved results into a printable / downloadable report — by reference, the rows never pass through the model. */
class CreateReport extends Tool
{
    public function name(): string
    {
        return 'create_report';
    }

    public function description(): string
    {
        return 'Make a printable and downloadable report (Print / CSV / Excel buttons appear in the chat) from results you already have (r1, r2 ...). It uses ALL saved rows of each result, not only the preview, so never copy rows into your answer for a report. Use it whenever the user asks for a report, a list to print, or a download.';
    }

    protected function properties(): array
    {
        return [
            'title' => ['type' => 'string'],
            'subtitle' => ['type' => 'string', 'description' => 'period / branch / filters, e.g. "1 Jan 2026 – 31 Oct 2026, all branches"'],
            'notes' => ['type' => 'string', 'description' => 'a short explanation printed under the tables; "" = none'],
            'sections' => [
                'type' => 'array',
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'result_id' => ['type' => 'string'],
                        'heading' => ['type' => 'string', 'description' => '"" = none'],
                        'columns' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'columns to keep, in order; [] = all'],
                    ],
                    'required' => ['result_id', 'heading', 'columns'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /** It writes the assistant's own tbl_ai_report row and snapshot file, never company data. */
    public function readOnly(): bool
    {
        return false;
    }

    public function status(array $input): string
    {
        return 'Building the report "'.mb_substr((string) ($input['title'] ?? ''), 0, 60).'"…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $sections = [];
        foreach ((array) ($input['sections'] ?? []) as $section) {
            $result = $context->results->get((string) ($section['result_id'] ?? ''));
            if ($result === null) {
                throw new RuntimeException('Unknown result id "'.($section['result_id'] ?? '').'". Use an id a tool returned in this conversation.');
            }

            $columns = $result['columns'];
            $rows = $result['rows'];
            $wanted = array_values(array_filter((array) ($section['columns'] ?? []), 'is_string'));
            if ($wanted !== []) {
                $index = [];
                foreach ($wanted as $name) {
                    $i = array_search($name, $columns, true);
                    if ($i === false) {
                        throw new RuntimeException("Result {$result['id']} has no column \"$name\". Its columns: ".implode(', ', $columns));
                    }
                    $index[] = $i;
                }
                $columns = $wanted;
                $rows = array_map(fn ($row) => array_map(fn ($i) => $row[$i] ?? null, $index), $rows);
            }

            $sections[] = ['heading' => (string) ($section['heading'] ?? ''), 'columns' => $columns, 'rows' => $rows];
        }
        if ($sections === []) {
            throw new RuntimeException('A report needs at least one section.');
        }

        $report = AiReports::create($context->userId, $context->conversationId, (string) ($input['title'] ?? 'Report'), $input['subtitle'] ?? null, $input['notes'] ?? null, $sections);
        $context->reports[] = $report;

        return 'Report "'.$report['title'].'" created with '.$report['rows'].' rows. The user now sees Print / CSV / Excel buttons for it; do not repeat its rows, just say what it contains.';
    }
}
