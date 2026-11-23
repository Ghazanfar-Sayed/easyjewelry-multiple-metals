{{--
  Added after the port — the "Karat Rates" / "Manual Rate" switch of an invoice entry page, placed
  in the input-group-append of Rate (Ounce). Same button as the bill's (enterbill), driven by
  .ej-karat-link in layouts/app.blade.php: connected, every line prices at the navbar karat rates
  (typed by hand or synced from the online feed); disconnected ("Manual Rate"), every line prices
  from this document's own, hand-typed Rate (Ounce).

  The hidden input carries the choice to the server, which works the lines out again
  (App\Support\ClassicInvoiceInput → InvoiceMath header 'karatrates'). It is not stored on the
  document; a post without it (every other page) means "connected", as before.
--}}
<button type="button" class="btn btn-success btn-sm ej-karat-link" style="white-space:nowrap"><i class="fas fa-link"></i> Karat Rates</button>
<input type="hidden" name="karatrates" class="ej-karat-link-state" value="1">
