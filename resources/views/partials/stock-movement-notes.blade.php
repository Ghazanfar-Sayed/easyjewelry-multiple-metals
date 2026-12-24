{{-- The notes under the Stock Movement report (App\Services\StockMovementReport), both UIs --}}
All weights are in grams. Net = Gross &minus; Stone. Pure is the fine metal content of the net weight, as stored on the documents: use the closing Pure to measure the metal capital.
Closing = Opening + Inward &minus; Outward. The figures are the Stock Ledger's; voided documents are left out.
@if ($report['branch_id'] === null)
  Transfers between branches are not counted as Inward or Outward; pick a branch to see them.
@endif
@unless ($report['one_metal'])
  Weights of different metals are not added up, so the GRAND TOTAL shows pieces only; pick one metal to see its weights there.
@endunless
