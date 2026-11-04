{{-- Port of modals/modaleditaccountopening.php (POST handler: Modals\ModaleditaccountopeningController) --}}
<form type="action" method="post" action="{{ url('/modals/modaleditaccountopening') }}">
@csrf
<x-edit-guard doc="account_opening" modal />
<div class="modal fade" id="editaccountopeningmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-people-arrows fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Edit Account Opening</b></h3>



      <div class="row">

            <div class="col-md-12">

              <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input  class="form-control" name="nameeditaccountopening" id="nameeditaccountopening"  autocomplete="off" readonly>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-building" style="color:black"></i></span>
                        </div>
                </div>


            </div>



    </div>

    <div class="row">

            <div class="col-md-6">

              <label>Currency Opening Balance</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input  class="form-control" name="currencyopeningbalance_ao" id="currencyopeningbalance_ao"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text currency_abbchange_accountopening"><b>{{ fetchcurrencyabb(1) }}</b></span>
                        </div>
                </div>


            </div>

            <div class="col-md-6">

                            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                <div class="input-group">
                                <select  class="form-control" name="currencyaccountopening_ao" id="currencyaccountopening_ao"  style="pointer-events:none" tabindex="-1"    readonly>
                                <option value="" disabled>Select Currency</option>
                                    {!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}
                                </select>
                                <div class="input-group-append">
                                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                                </div>
                        </div>


            </div>

            <div class="col-md-12" id="openingfromrowaccountopening">
                            <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                <div class="input-group">
                                <select class="form-control" name="openingfromaccountopening" id="openingfromaccountopening">
                                </select>
                                <div class="input-group-append">
                                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                                </div>
                        </div>
                        <small class="text-muted">The shareholder on the other side: a debit (positive) here credits them, a credit (negative) here debits them.</small>
            </div>





    </div>




          <input name="editaccountopeningid" id="editaccountopeningid" value="" style="display:none">




      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditaccountopening" name="saveeditaccountopening" value="saveeditaccountopening">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
  <script>
          $(document).ready (function (){

            var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};
            var weight_accuracy = {{ (int) $weight_accuracy }};
            var amount_accuracy = {{ (int) $amount_accuracy }};



            const autonumericamount = {
                modifyValueOnWheel: false,
                unformatOnSubmit : true,
                decimalPlaces : amount_accuracy,
                };

            AutoNumeric.multiple("#currencyopeningbalance_ao",null, autonumericamount);

            // "From" is required once the opening has an amount; zero has no other side
            $('#currencyopeningbalance_ao,#openingfromaccountopening').on('keyup change openingfrom', function() {
                    var from = $('#openingfromaccountopening');
                    from.prop('required', from.data('needed') === true && $('#openingfromrowaccountopening').is(':visible') && Number(AutoNumeric.getNumber('#currencyopeningbalance_ao')) !== 0);
            });

            $('#currencyaccountopening_ao').on('change', function() {
                    var ptype = 2;
                    var pid = $(this).val();


                                $.ajax({

                                        url:"{{ url('/ajax/ajaxedit') }}",
                                        method:"get",
                                        data:{id:pid,type:ptype},
                                        success:function(data){
                                            $('.currency_abbchange_accountopening').html('<b>'+data['currency_abbreviation']+'</b>');
                                        }

                                    })
             });


          });
  </script>
