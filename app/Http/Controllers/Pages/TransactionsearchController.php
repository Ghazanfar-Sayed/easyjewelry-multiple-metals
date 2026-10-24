<?php

namespace App\Http\Controllers\Pages;

use App\Services\TransactionSearch;
use App\Support\Legacy;
use Illuminate\Http\Request;

/**
 * Added after the port — "Transaction Search" (/transactionsearch): a party's whole history, or every
 * document carrying an amount or a weight, across all transaction tables. See
 * App\Services\TransactionSearch; the History button of View Parties opens it with ?party=.
 *
 * No legacy file to grant it: roles that may open viewparties.php may open it
 * (EnsureAllowedUrl::ALIASES); each document type still needs its own view permission.
 */
class TransactionsearchController extends PageController
{
    public function index(Request $request)
    {
        $input = $request->only(['party', 'amount', 'amount_margin', 'grams', 'grams_margin', 'kind', 'period', 'fromdate', 'todate', 'branch', 'types']);

        $search = app(TransactionSearch::class);
        $criteria = TransactionSearch::criteria($input);
        $result = $search->search($criteria);

        $rows = $search->present($result['rows']);
        $truncated = $result['truncated'];
        $summary = $criteria['party'] > 0 ? $search->partySummary($criteria['party'], $result['rows']) : null;
        $types = TransactionSearch::types();
        $sessionbranch = Legacy::sessionBranch();
        $allBranches = Legacy::branch() === 0;

        return view('pages.transactionsearch', compact('input', 'criteria', 'rows', 'truncated', 'summary', 'types', 'sessionbranch', 'allBranches'));
    }
}
