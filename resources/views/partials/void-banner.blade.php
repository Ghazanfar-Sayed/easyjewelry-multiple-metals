{{-- FTA plan R1.6: the VOID notice of a classic view page — $kind ('invoice', 'bill', 'salesreturn',
     'purchasereturn') and $id; nothing when the document is not voided. --}}
@php($voidInfo = \App\Support\VoidedDocument::info($kind, $id))
@if ($voidInfo)
  <div class="alert alert-danger" role="alert" style="font-size:1.1em">
    <b style="letter-spacing:.15em">VOID</b> — {{ \App\Support\VoidedDocument::describe($voidInfo) }}.
    Every amount is zero; its number is kept in the register of voided documents. It cannot be edited.
  </div>
@endif
