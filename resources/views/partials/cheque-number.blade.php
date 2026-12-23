{{-- Enter / Edit / View Cheque: the number and the date printed on the bank's cheque (tbl_expense_main.chequenumber, chequedate), only when
     the Payment terms are Cheque (partials.cheque-payment-js). The document's own number is the Voucher #.
     $chequenumber, $chequedate: as stored, none on a new cheque. A date after the voucher's is a post dated cheque:
     the bank goes down on that day (App\Support\PostDatedCheque). --}}
<div class="col-md-3 cheque-number">
  <label for="chequenumber">Cheque number</label>
  <div class="input-group">
    <input type="text" class="form-control" name="chequenumber" id="chequenumber" value="{{ old('chequenumber', $chequenumber ?? '') }}" maxlength="200" autocomplete="off">
    <div class="input-group-append">
      <span class="input-group-text"><i class="fas fa-money-check" style="color:black"></i></span>
    </div>
  </div>
</div>
<div class="col-md-3 cheque-number">
  <label for="chequedate">Cheque date</label>
  <div class="input-group">
    <input type="text" class="form-control" name="chequedate" id="chequedate" value="{{ old('chequedate', ($chequedate ?? null) ? date('d/m/Y', strtotime($chequedate)) : '') }}" placeholder="dd/mm/yyyy" autocomplete="off">
    <div class="input-group-append">
      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
    </div>
  </div>
  <small class="form-text text-muted" id="chequedatehint"></small>
</div>
