<?php

namespace App\Http\Controllers\Pages;

use App\Support\Legacy;
use App\Support\PurityDifference;
use App\Support\VoidedDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Port of viewnonbarcodes.php — in/out ledger of a non-barcodeable item (?id=item&branch=). */
class ViewnonbarcodesController extends PageController
{
    public function index(Request $request)
    {
        $sessionbranch = Legacy::sessionBranch();
        $weight_accuracy = (int) cfg('weight_accuracy');

        $id = (int) $request->query('id', 0);

        $rowitemcode = DB::table('tbl_item')->where('id', $id)->first();

        $cbranch = $request->query('branch');
        if ($cbranch == null || $cbranch == 0) {
            if ($sessionbranch == 'branch') {
                $cfrombranch = 'from_branch';
                $ctobranch = 'to_branch';
            } else {
                $cfrombranch = $sessionbranch;
                $ctobranch = $sessionbranch;
            }
            $cbranch = $sessionbranch;
        } else {
            $cbranch = (int) $cbranch;
            $cfrombranch = $cbranch;
            $ctobranch = $cbranch;
        }

        // Collect all transactions into an array to compute running balance accurately
        $transactions = [];

        // 1. In - Metal Purchase
        $q = DB::table('tbl_bill_details')->where('item_id', $id);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowin) {
            $rowinmain = DB::table('tbl_bill')->where('id', $rowin->bill_id)->first();
            if ($rowinmain && ! VoidedDocument::rowVoided($rowinmain)) { // a voided document is not listed
                $transactions[] = [
                    'timestamp' => strtotime($rowinmain->date),
                    'date' => $rowinmain->date,
                    'type' => 'In - Metal Purchase',
                    'id' => $rowin->bill_id,
                    'quantity' => $rowin->quantity,
                    'gweight' => $rowin->gweight,
                    'pweight' => PurityDifference::stockWeight($rowin), // at the standard purity
                    'branch' => fetchbranchname($rowin->branch),
                    'is_in' => true,
                ];
            }
        }

        // 2. In - Metal Opening
        $q = DB::table('tbl_opening_details')->where('item_id', $id);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowin) {
            $rowinmain = DB::table('tbl_opening')->where('id', $rowin->opening_id)->first();
            if ($rowinmain) {
                $transactions[] = [
                    'timestamp' => strtotime($rowinmain->date),
                    'date' => $rowinmain->date,
                    'type' => 'In - Metal Opening',
                    'id' => $rowin->opening_id,
                    'quantity' => $rowin->quantity,
                    'gweight' => $rowin->gweight,
                    'pweight' => $rowin->pweight,
                    'branch' => fetchbranchname($rowin->branch),
                    'is_in' => true,
                ];
            }
        }

        // 3. In - Metal Sales Return
        $q = DB::table('tbl_sales_return_details')->where('item_id', $id);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowin) {
            $rowinmain = DB::table('tbl_sales_return')->where('id', $rowin->salesreturn_id)->first();
            if ($rowinmain && ! VoidedDocument::rowVoided($rowinmain)) { // a voided document is not listed
                $transactions[] = [
                    'timestamp' => strtotime($rowinmain->date),
                    'date' => $rowinmain->date,
                    'type' => 'In - Metal Sales Return',
                    'id' => $rowin->salesreturn_id,
                    'quantity' => $rowin->quantity,
                    'gweight' => $rowin->gweight,
                    'pweight' => $rowin->pweight,
                    'branch' => fetchbranchname($rowin->branch),
                    'is_in' => true,
                ];
            }
        }

        // 4. In - Metal Exchange
        $q = DB::table('tbl_exchange_metal_details')->where('item_id', $id)->where('type', 2);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowin) {
            $rowinmain = DB::table('tbl_exchange_metal')->where('id', $rowin->exchange_metal_id)->first();
            if ($rowinmain) {
                $transactions[] = [
                    'timestamp' => strtotime($rowinmain->date),
                    'date' => $rowinmain->date,
                    'type' => 'In - Metal Exchange',
                    'id' => $rowin->exchange_metal_id,
                    'quantity' => $rowin->quantity,
                    'gweight' => $rowin->gweight,
                    'pweight' => $rowin->pweight,
                    'branch' => fetchbranchname($rowin->branch),
                    'is_in' => true,
                ];
            }
        }

        // 5. In - Metal Transaction
        $q = DB::table('tbl_transaction_metal')->where('to_party', 0)->where('item_id', $id)->where('type', 2);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowin) {
            $transactions[] = [
                'timestamp' => strtotime($rowin->date),
                'date' => $rowin->date,
                'type' => 'In - Metal Transaction',
                'id' => $rowin->id,
                'quantity' => $rowin->quantity,
                'gweight' => $rowin->gweight,
                'pweight' => $rowin->pweight,
                'branch' => fetchbranchname($rowin->branch),
                'is_in' => true,
            ];
        }

        // 6. Out - Metal Purchase Return
        $q = DB::table('tbl_purchase_return_details')->where('item_id', $id);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowout) {
            $rowoutmain = DB::table('tbl_purchase_return')->where('id', $rowout->purchasereturn_id)->first();
            if ($rowoutmain && ! VoidedDocument::rowVoided($rowoutmain)) { // a voided document is not listed
                $transactions[] = [
                    'timestamp' => strtotime($rowoutmain->date),
                    'date' => $rowoutmain->date,
                    'type' => 'Out - Metal Purchase Return',
                    'id' => $rowout->purchasereturn_id,
                    'quantity' => $rowout->quantity,
                    'gweight' => $rowout->gweight,
                    'pweight' => PurityDifference::stockWeight($rowout), // at the standard purity
                    'branch' => fetchbranchname($rowout->branch),
                    'is_in' => false,
                ];
            }
        }

        // 7. Out - Metal Exchange
        $q = DB::table('tbl_exchange_metal_details')->where('item_id', $id)->where('type', 1);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowout) {
            $rowoutmain = DB::table('tbl_exchange_metal')->where('id', $rowout->exchange_metal_id)->first();
            if ($rowoutmain) {
                $transactions[] = [
                    'timestamp' => strtotime($rowoutmain->date),
                    'date' => $rowoutmain->date,
                    'type' => 'Out - Metal Exchange',
                    'id' => $rowout->exchange_metal_id,
                    'quantity' => $rowout->quantity,
                    'gweight' => $rowout->gweight,
                    'pweight' => $rowout->pweight,
                    'branch' => fetchbranchname($rowout->branch),
                    'is_in' => false,
                ];
            }
        }

        // 8. Out - Metal Sales
        $q = DB::table('tbl_invoice_details')->where('item_id', $id);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowout) {
            $rowoutmain = DB::table('tbl_invoice')->where('id', $rowout->invoice_id)->first();
            if ($rowoutmain && ! VoidedDocument::rowVoided($rowoutmain)) { // a voided document is not listed
                $transactions[] = [
                    'timestamp' => strtotime($rowoutmain->date),
                    'date' => $rowoutmain->date,
                    'type' => 'Out - Metal Sales',
                    'id' => $rowout->invoice_id,
                    'quantity' => $rowout->quantity,
                    'gweight' => $rowout->gweight,
                    'pweight' => $rowout->pweight,
                    'branch' => fetchbranchname($rowout->branch),
                    'is_in' => false,
                ];
            }
        }

        // 9. Out - Metal Transaction
        $q = DB::table('tbl_transaction_metal')->where('to_party', 0)->where('item_id', $id)->where('type', 1);
        branch_scope($q, 'branch', $cbranch);
        foreach ($q->get() as $rowout) {
            $transactions[] = [
                'timestamp' => strtotime($rowout->date),
                'date' => $rowout->date,
                'type' => 'Out - Metal Transaction',
                'id' => $rowout->id,
                'quantity' => $rowout->quantity,
                'gweight' => $rowout->gweight,
                'pweight' => $rowout->pweight,
                'branch' => fetchbranchname($rowout->branch),
                'is_in' => false,
            ];
        }

        // 10. In - Metal Transfer
        $q = DB::table('tbl_transfer_metal')->where('item_id', $id);
        branch_scope($q, 'to_branch', $ctobranch);
        foreach ($q->get() as $rowin) {
            $transactions[] = [
                'timestamp' => strtotime($rowin->date),
                'date' => $rowin->date,
                'type' => 'In - Contra',
                'id' => $rowin->id,
                'quantity' => $rowin->quantity,
                'gweight' => $rowin->gweight,
                'pweight' => $rowin->pweight,
                'branch' => fetchbranchname($rowin->to_branch),
                'is_in' => true,
            ];
        }

        // 11. Out - Metal Transfer
        $q = DB::table('tbl_transfer_metal')->where('item_id', $id);
        branch_scope($q, 'from_branch', $cfrombranch);
        foreach ($q->get() as $rowout) {
            $transactions[] = [
                'timestamp' => strtotime($rowout->date),
                'date' => $rowout->date,
                'type' => 'Out - Contra',
                'id' => $rowout->id,
                'quantity' => $rowout->quantity,
                'gweight' => $rowout->gweight,
                'pweight' => $rowout->pweight,
                'branch' => fetchbranchname($rowout->from_branch),
                'is_in' => false,
            ];
        }

        // Step 1: Sort chronologically (oldest first) to calculate running balance correctly
        usort($transactions, function ($a, $b) {
            return $a['timestamp'] <=> $b['timestamp'];
        });

        // Calculate running balance and totals
        $running_balance = 0;
        $total_gweight = 0;
        $total_pweight = 0;
        $total_quantity = 0;
        $total_credit = 0;
        $total_debit = 0;

        foreach ($transactions as &$tx) {
            if ($tx['is_in']) {
                $running_balance += $tx['gweight'];
                $total_credit += $tx['gweight'];
            } else {
                $running_balance -= $tx['gweight'];
                $total_debit += $tx['gweight'];
            }
            $tx['balance'] = $running_balance;

            $total_gweight += $tx['is_in'] ? $tx['gweight'] : -$tx['gweight'];
            $total_pweight += $tx['is_in'] ? $tx['pweight'] : -$tx['pweight'];
            $total_quantity += $tx['is_in'] ? $tx['quantity'] : -$tx['quantity'];
        }
        unset($tx);

        $item_code = (string) ($rowitemcode->item_code ?? '');

        // Step 2: Re-sort transactions so that rows meeting the specific item code & purity criteria appear at the top
        usort($transactions, function ($a, $b) use ($item_code) {
            $purity_a = ($a['gweight'] > 0) ? ($a['pweight'] / $a['gweight']) : 0;
            $purity_b = ($b['gweight'] > 0) ? ($b['pweight'] / $b['gweight']) : 0;

            $is_high_a = 0;
            if (strpos($item_code, '21') === 0 && $purity_a > 0.880) {
                $is_high_a = 1;
            } elseif (strpos($item_code, '22') === 0 && $purity_a > 0.920) {
                $is_high_a = 1;
            } elseif (strpos($item_code, '18') === 0 && $purity_a > 0.750) {
                $is_high_a = 1;
            }

            $is_high_b = 0;
            if (strpos($item_code, '21') === 0 && $purity_b > 0.880) {
                $is_high_b = 1;
            } elseif (strpos($item_code, '22') === 0 && $purity_b > 0.920) {
                $is_high_b = 1;
            } elseif (strpos($item_code, '18') === 0 && $purity_b > 0.750) {
                $is_high_b = 1;
            }

            // If one matches the criteria and the other doesn't, prioritize it
            if ($is_high_a !== $is_high_b) {
                return $is_high_b <=> $is_high_a;
            }

            // Otherwise, keep them sorted by date descending (newest first)
            return $b['timestamp'] <=> $a['timestamp'];
        });

        // Row highlight flag (same prefix / purity thresholds)
        foreach ($transactions as &$tx) {
            $purity_val = ($tx['gweight'] > 0) ? ($tx['pweight'] / $tx['gweight']) : 0;
            $highlight_row = false;
            if (strpos($item_code, '21') === 0 && $purity_val > 0.880) {
                $highlight_row = true;
            } elseif (strpos($item_code, '22') === 0 && $purity_val > 0.920) {
                $highlight_row = true;
            } elseif (strpos($item_code, '18') === 0 && $purity_val > 0.750) {
                $highlight_row = true;
            }
            $tx['row_style'] = $highlight_row ? ' style="background-color: #fff3cd;"' : '';
        }
        unset($tx);

        return view('pages.viewnonbarcodes', compact(
            'rowitemcode', 'item_code', 'transactions', 'weight_accuracy',
            'total_gweight', 'total_pweight', 'total_quantity', 'total_credit', 'total_debit'
        ));
    }
}
