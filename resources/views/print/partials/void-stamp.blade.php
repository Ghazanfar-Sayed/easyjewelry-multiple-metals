{{-- FTA plan R1.6: a voided document prints with a VOID stamp across the sheet and the reason on top.
     $voidStamp: VoidedDocument::info() of the document (shared by the print controller), or null. --}}
@if (! empty($voidStamp))
  <style>
    .ej-void-stamp { position: fixed; top: 45%; left: 50%; transform: translate(-50%, -50%) rotate(-28deg); z-index: 1500;
      pointer-events: none; font: bold 150px/1 Arial, Helvetica, sans-serif; letter-spacing: .12em; color: rgba(220, 38, 38, .32);
      border: 12px solid rgba(220, 38, 38, .32); border-radius: 18px; padding: 10px 40px; }
    .ej-void-note { margin: 6px auto; max-width: 210mm; padding: 6px 10px; border: 2px solid #dc2626; color: #b91c1c;
      font: bold 13px/1.4 Arial, Helvetica, sans-serif; text-align: center; }
  </style>
  <div class="ej-void-stamp" aria-hidden="true">VOID</div>
  <div class="ej-void-note">VOID — {{ \App\Support\VoidedDocument::describe($voidStamp) }}. Every amount is zero.</div>
@endif
