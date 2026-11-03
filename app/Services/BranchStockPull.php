<?php

namespace App\Services;

use App\Exceptions\BranchStockPullException;
use App\Exceptions\ClosedPeriodException;
use App\Filament\Pages\TransferMetal;
use App\Support\ClosingDate;
use App\Support\Legacy;
use App\Support\LegacyAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * PORT-ERA ADDITION: Create Invoice, a barcode in stock in another branch than the invoice's. The item
 * box offers it ("… in Branch 2 · transfer on save") and the line is filled and marked like any
 * barcode; nothing is written until the invoice is saved. Saving then lists the marked lines and, once
 * the user agrees, records one multiple Transfer Metal (TransferMetal::transferMultiple()) to the
 * invoice branch, dated like the invoice, in the same database transaction as the invoice, which then
 * sells the new copies of the barcodes. Not agreed: nothing is saved.
 *
 * Only for users who may create transfers (transfer_metal.create).
 */
class BranchStockPull
{
    /** The barcode in stock in other branches (exact barcode number, like the Transfer Metal scan box). */
    public static function elsewhere(?string $barcode, int|string|null $branch): Collection
    {
        $barcode = trim((string) $barcode);
        $branch = is_numeric($branch) ? (int) $branch : 0;

        // all branches: every branch's stock is listed already
        if ($barcode === '' || $branch === 0 || ! LegacyAccess::can('transfer_metal.create')) {
            return collect();
        }

        $rows = DB::table('tbl_item_barcode')
            ->where('barcode', $barcode)
            ->where('branch', '!=', $branch)
            ->where('gweight', '!=', 0)->where('available', 0)->where('layaway', 0)->where('soldtoshopify', 0)
            ->orderBy('id')
            ->limit(10)
            ->get(['id', 'barcode', 'description', 'branch']);

        return $rows->map(fn ($row) => self::row($row));
    }

    /**
     * The barcodes of $ids that are not in $branch (the lines to transfer on save), by id.
     *
     * @param  iterable<int|string|null>  $ids
     * @return array<int, object{id: int, barcode: string, description: string, branch: int, branchname: string}>
     */
    public static function foreign(iterable $ids, int|string|null $branch): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', [...$ids]))));
        $branch = is_numeric($branch) ? (int) $branch : 0;
        if ($ids === [] || $branch === 0) {
            return [];
        }

        $out = [];
        foreach (DB::table('tbl_item_barcode')->whereIn('id', $ids)->where('branch', '!=', $branch)->orderBy('id')->get(['id', 'barcode', 'description', 'branch']) as $row) {
            $out[(int) $row->id] = self::row($row);
        }

        return $out;
    }

    /** "000123 — in Branch 2 · transfer on save" */
    public static function label(object $row): string
    {
        return trim($row->barcode.' — in '.$row->branchname.' · transfer on save');
    }

    /** "000123 (Branch 2), 000124 (Branch 3)" */
    public static function summary(array $rows): string
    {
        return implode(', ', array_map(fn ($row) => $row->barcode.' ('.$row->branchname.')', array_values($rows)));
    }

    /**
     * Transfer the barcodes to $toBranch, all or none (call it inside the save's transaction): each
     * old tbl_item_barcode id => the id of its new copy in $toBranch.
     *
     * @param  array<int>  $ids
     * @return array<int, int>
     *
     * @throws BranchStockPullException the user-facing reason (no permission, closed period, not in stock …)
     */
    public static function pullMany(array $ids, int $toBranch, ?string $date): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return [];
        }
        if (! LegacyAccess::can('transfer_metal.create')) {
            throw new BranchStockPullException('You are not allowed to transfer items between branches.');
        }
        // validatepermission(): a branch user sells only in their own branch
        if ($toBranch <= 0 || (Legacy::branch() !== 0 && Legacy::branch() !== $toBranch)) {
            throw new BranchStockPullException('Choose the branch of the invoice first.');
        }

        $date = todbdate($date) ?? date('Y-m-d');

        // closing date: closed when the destination or any source branch is
        $from = DB::table('tbl_item_barcode')->whereIn('id', $ids)->pluck('branch')->map(fn ($b) => (int) $b)->all();
        try {
            ClosingDate::instance()->guard(ClosingDate::at($date, array_values(array_unique([...$from, $toBranch]))));
        } catch (ClosedPeriodException $e) {
            throw new BranchStockPullException($e->getMessage());
        }

        return DB::transaction(function () use ($ids, $toBranch, $date) {
            $result = TransferMetal::transferMultiple($ids, $toBranch, $date);
            if (count($result['created']) !== count($ids)) {
                throw new BranchStockPullException('Nothing was transferred or saved. '.TransferMetal::multipleOutcome($result, $toBranch)[1]);
            }

            $map = [];
            foreach ($result['created'] as $transferId) {
                $transfer = DB::table('tbl_transfer_metal')->where('id', $transferId)->first(['item_details_id']);
                $map[(int) $transfer->item_details_id] = (int) DB::table('tbl_item_barcode')->where('in_type', 5)->where('in_ref_id', $transferId)->value('id');
            }

            return $map;
        });
    }

    protected static function row(object $row): object
    {
        return (object) [
            'id' => (int) $row->id,
            'barcode' => (string) $row->barcode,
            'description' => (string) $row->description,
            'branch' => (int) $row->branch,
            'branchname' => (string) (fetchbranchname($row->branch) ?: 'Branch '.$row->branch),
        ];
    }
}
