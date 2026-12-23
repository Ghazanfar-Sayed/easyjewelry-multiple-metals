{{-- Enter / Edit / View Cheque: the number printed on the bank's cheque (tbl_expense_main.chequenumber), only when
     the Payment terms are Cheque (partials.cheque-payment-js). The document's own number is the Voucher #.
     $chequenumber: the stored number, none on a new cheque. --}}
<div class="col-md-4 cheque-number">
  <label for="chequenumber">Cheque number</label>
  <div class="input-group">
    <input type="text" class="form-control" name="chequenumber" id="chequenumber" value="{{ old('chequenumber', $chequenumber ?? '') }}" maxlength="200" autocomplete="off">
    <div class="input-group-append">
      <span class="input-group-text"><i class="fas fa-money-check" style="color:black"></i></span>
    </div>
  </div>
</div>
