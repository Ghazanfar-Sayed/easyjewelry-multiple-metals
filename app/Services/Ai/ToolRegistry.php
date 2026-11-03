<?php

namespace App\Services\Ai;

use App\Services\Ai\Tools\BusinessSummary;
use App\Services\Ai\Tools\Calculate;
use App\Services\Ai\Tools\CreateReminder;
use App\Services\Ai\Tools\CreateReport;
use App\Services\Ai\Tools\DescribeTables;
use App\Services\Ai\Tools\DraftPurchaseBill;
use App\Services\Ai\Tools\DraftTransaction;
use App\Services\Ai\Tools\ListRecords;
use App\Services\Ai\Tools\RunReport;
use App\Services\Ai\Tools\SearchAppGuide;
use App\Services\Ai\Tools\Tool;

/**
 * The agent's tools, always in the same order and the same for every user (the tool list is the
 * first part of the cached prompt; what a user may see is checked inside each tool). There is no
 * SQL tool and no tool that writes company data: data comes through controlled tools only, and a
 * transaction is only ever a draft a person saves (draft_transaction, draft_purchase_bill). The one
 * thing written directly is a reminder (create_reminder: not money, undoable from the chat).
 */
class ToolRegistry
{
    /** @return array<string, Tool> */
    public static function all(): array
    {
        $out = [];
        foreach ([new BusinessSummary, new RunReport, new ListRecords, new Calculate, new CreateReport, new DraftTransaction, new DraftPurchaseBill, new CreateReminder, new SearchAppGuide, new DescribeTables] as $tool) {
            $out[$tool->name()] = $tool;
        }

        return $out;
    }
}
