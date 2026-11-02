<?php

namespace App\Services\Ai;

use App\Services\Ai\Tools\BusinessSummary;
use App\Services\Ai\Tools\CreateReport;
use App\Services\Ai\Tools\DescribeTables;
use App\Services\Ai\Tools\QueryDatabase;
use App\Services\Ai\Tools\RunReport;
use App\Services\Ai\Tools\SearchAppGuide;
use App\Services\Ai\Tools\Tool;
use App\Services\Ai\Tools\ToolContext;

/**
 * The agent's tools, always in the same order (the tool list is the first part of the cached
 * prompt). Users without SQL access get the list without describe_tables / query_database.
 */
class ToolRegistry
{
    /** @return array<string, Tool> */
    public static function for(ToolContext $context): array
    {
        $tools = [new BusinessSummary, new RunReport];
        if ($context->maySql()) {
            $tools[] = new DescribeTables;
            $tools[] = new QueryDatabase;
        }
        $tools[] = new CreateReport;
        $tools[] = new SearchAppGuide;

        $out = [];
        foreach ($tools as $tool) {
            $out[$tool->name()] = $tool;
        }

        return $out;
    }
}
