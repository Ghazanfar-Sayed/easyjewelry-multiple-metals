{{-- Enter / Edit / View Cheque: the number and the date printed on the bank's cheque (tbl_expense_main.chequenumber, chequedate): the
     number when the Payment terms are Cheque or PDC, the date for a PDC only (partials.cheque-payment-js). The document's own number is the Voucher #.
     $chequenumber, $chequedate: as stored, none on a new cheque. The bank of a PDC
     goes down on the cheque date (App\Support\PostDatedCheque). --}}
<div class="col-md-3 cheque-number">
  <label for="chequenumber">Cheque number</label>
  <div class="input-group">
    <input type="text" class="form-control" name="chequenumber" id="chequenumber" value="{{ old('chequenumber', $chequenumber ?? '') }}" maxlength="200" autocomplete="off">
    <div class="input-group-append">
      <span class="input-group-text"><i class="fas fa-money-check" style="color:black"></i></span>
    </div>
  </div>
</div>
<div class="col-md-3 cheque-date">
  <label for="chequedate">Cheque date</label> <i class="fas fa-chevron-circle-right" style="color:red"></i>
  <div class="input-group">
    <input type="text" class="form-control" name="chequedate" id="chequedate" value="{{ old('chequedate', ($chequedate ?? null) ? date('d/m/Y', strtotime($chequedate)) : '') }}" placeholder="dd/mm/yyyy" autocomplete="off">
    <div class="input-group-append">
      <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
    </div>
  </div>
  <small class="form-text text-muted cheque-from-account">Post dated: the bank goes down on this date.</small>
</div>
