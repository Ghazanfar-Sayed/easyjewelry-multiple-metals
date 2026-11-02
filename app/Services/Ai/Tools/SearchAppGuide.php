<?php

namespace App\Services\Ai\Tools;

use App\Services\Ai\KnowledgeGraph;

/** "How do I ..." questions: the pages, sidebar forms and business rules of the software. */
class SearchAppGuide extends Tool
{
    public function name(): string
    {
        return 'search_app_guide';
    }

    public function description(): string
    {
        return 'Search the map of this software (every page and sidebar form of the Classic UI and the Panel, where it is in the menu, its URL, what it does, the tables it uses, and the documented business rules such as how profit, VAT or FIFO are worked out). Use it for questions on how to use the software or how a figure is calculated. Only pages the user may open are returned.';
    }

    protected function properties(): array
    {
        return [
            'query' => ['type' => 'string', 'description' => 'keywords, e.g. "add customer", "print invoice again", "profit calculation"'],
        ];
    }

    public function status(array $input): string
    {
        return 'Looking up the software guide…';
    }

    public function run(array $input, ToolContext $context): string
    {
        $hits = KnowledgeGraph::searchGuide((string) ($input['query'] ?? ''), 6);
        if ($hits === []) {
            return 'Nothing in the software guide matches. Try other words (the software says "party" for customers and suppliers, "metal" for gold, "bill" for purchases).';
        }

        $out = [];
        foreach ($hits as $hit) {
            $out[] = '- '.$hit['title'].' ['.$hit['type'].($hit['ui'] !== '' ? ', '.$hit['ui'] : '').']'
                .($hit['menu'] !== '' ? "\n  menu: ".$hit['menu'] : '')
                .($hit['url'] !== '' ? "\n  url: ".$hit['url'] : '')
                ."\n  ".$hit['what_it_does']
                .($hit['tables'] !== [] ? "\n  tables: ".implode(', ', $hit['tables']) : '');
        }

        return implode("\n", $out);
    }
}
