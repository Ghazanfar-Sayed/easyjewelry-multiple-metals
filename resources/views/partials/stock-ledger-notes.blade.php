{{-- The valuation rules of the Stock Ledger (App\Services\StockLedgerService), shared by both UIs. --}}
<ul>
  <li><b>Barcoded pieces</b> are valued at their own cost: the metal at the cost per pure gram of the bill line they were bought on (subtotal less making, excluding VAT, in {{ fetchcurrencyabb(1) }}), plus their making (unit making × gross weight).</li>
  <li><b>Non-barcoded items</b> are valued FIFO, exactly as the FIFO gross profit on <i>Position &amp; Non-Barcoded Profit</i>: every item is one cost pool for the whole company.</li>
  <li><b>≈ deemed value</b>: the document carries no price (an opening, an exchange, metal received, a sales return, an Unfix bill without a metal rate). The metal is valued at the item's average priced purchase cost per gram up to that date, else at the rate of the item's metal: gold at the gold rate of the date, other metals at today's rate per pure gram on <i>Metal Types</i> (that rate keeps no history).</li>
  <li><b>Metals</b>: every item is valued at the rate of its own metal. A metal tab (Gold, Silver …) shows the items of that metal only, with their weights; <i>All metals</i> adds up quantities and values only, because grams of different metals are never added together.</li>
  <li><b>Metal revaluations</b> (posted only) change the weight. For a barcoded piece the value follows its new weight and making; for a non-barcoded item the FIFO cost is unchanged.</li>
  @if ($branchId === null)
    <li><b>All branches</b>: transfers between branches are left out, because they do not change the company's stock.</li>
  @else
    <li><b>One branch</b>: transfers are an In or an Out. A non-barcoded transfer is valued at the item's average FIFO cost on hand that day, so a branch's non-barcoded value is its share of the company pool.</li>
  @endif
  <li>A document dated after the period is not counted. A movement whose document no longer exists counts before every period.</li>
  <li>Shopify sales leave no document behind: a piece sold on Shopify stays in stock here, as in the Items list, and its status says so.</li>
</ul>
