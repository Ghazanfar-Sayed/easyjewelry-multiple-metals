{{-- Port of modals/modaleditpartyopening.php (POST handler: Modals\ModaleditpartyopeningController) --}}
<form type="action" method="post" action="{{ url('/modals/modaleditpartyopening') }}">
@csrf
<x-edit-guard doc="party_opening" modal />
<div class="modal fade" id="editpartyopeningmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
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

      <h3 style="text-align:center"><b>Edit Party Opening</b></h3>



      <div class="row">

            <div class="col-md-12">

              <label>Party Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input  class="form-control" name="partynameeditpartyopening" id="partynameeditpartyopening"  autocomplete="off" readonly>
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
                        <input  class="form-control" name="currencyopeningbalance" id="currencyopeningbalance"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text currency_abbchange_partyopening"><b>{{ fetchcurrencyabb(1) }}</b></span>
                        </div>
                </div>


            </div>

            <div class="col-md-4">

                            <label>Currency </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                <div class="input-group">
                                <select  class="form-control" name="currencypartyopening" id="currencypartyopening"  style="pointer-events:none" tabindex="-1"    readonly>
                                <option value="" disabled>Select Currency</option>
                                    {!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}
                                </select>
                                <div class="input-group-append">
                                    <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                                </div>
                        </div>


            </div>

             <div class="col-md-2">

                            <label>Type </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                <div class="input-group">
                                <select  class="form-control" name="currencyopeningcreditdebitpartyopening" id="currencyopeningcreditdebitpartyopening"   />
                                <option value="" disabled>Select Type</option>
                                <option value="0" >Credit</option>
                                <option value="1" >Debit</option>


                                </select>
                                <div class="input-group-append">
                                    <span class="input-group-text"></span>
                                </div>
                        </div>


            </div>


         <div class="col-md-8">
             <label>Metal Opening Balance</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input  class="form-control" name="metalopeningbalance" id="metalopeningbalance"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><b>g</b></span>
                        </div>
                </div>
            </div>

           {{-- Gold or Silver: which sheet of the Trial Balance the metal opening is on (App\Support\Metal) --}}
           <div class="col-md-2">
                <label>Metal</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <select class="form-control" name="metalopeningmetalpartyopening" id="metalopeningmetalpartyopening" required>
                    @foreach (\App\Support\Metal::options() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>

           <div class="col-md-2">
                            <label>Type </label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                <div class="input-group">
                                <select  class="form-control" name="metalopeningcreditdebitpartyopening" id="metalopeningcreditdebitpartyopening" />
                                <option value="" disabled>Select Type</option>
                                <option value="0" >Credit</option>
                                <option value="1" >Debit</option>


                                </select>
                                <div class="input-group-append">
                                    <span class="input-group-text"></span>
                                </div>
                        </div>


            </div>

           <div class="col-md-12" id="openingfromrowpartyopening">
                            <label>From</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                                <div class="input-group">
                                <select class="form-control" name="openingfrompartyopening" id="openingfrompartyopening">
                                </select>
                                <div class="input-group-append">
                                    <span class="input-group-text"><i class="fas fa-user-tie" style="color:black"></i></span>
                                </div>
                        </div>
                        <small class="text-muted">The shareholder on the other side: a debit here credits them, a credit here debits them.</small>
            </div>



    </div>




          <input name="editpartyopeningid" id="editpartyopeningid" value="" style="display:none">




      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveeditpartyopening" name="saveeditpartyopening" value="saveeditpartyopening">Save</button>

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




            const autonumericweight = {
                modifyValueOnWheel: false,
                unformatOnSubmit : true,
                decimalPlaces : weight_accuracy,
                minimumValue: 0,

                };

            AutoNumeric.multiple("#metalopeningbalance",null, autonumericweight);



            const autonumericamount = {
                modifyValueOnWheel: false,
                unformatOnSubmit : true,
                decimalPlaces : amount_accuracy,
                minimumValue: 0,

                };

            AutoNumeric.multiple("#currencyopeningbalance",null, autonumericamount);

            // "From" is required once the opening has an amount; zero has no other side
            $('#currencyopeningbalance,#metalopeningbalance,#openingfrompartyopening').on('keyup change openingfrom', function() {
                    var hasamount = Number(AutoNumeric.getNumber('#currencyopeningbalance')) !== 0 || Number(AutoNumeric.getNumber('#metalopeningbalance')) !== 0;
                    var from = $('#openingfrompartyopening');
                    from.prop('required', from.data('needed') === true && $('#openingfromrowpartyopening').is(':visible') && hasamount);
            });

            $('#currencypartyopening').on('change', function() {
                    var ptype = 2;
                    var pid = $(this).val();


                                $.ajax({

                                        url:"{{ url('/ajax/ajaxedit') }}",
                                        method:"get",
                                        data:{id:pid,type:ptype},
                                        success:function(data){
                                            $('.currency_abbchange_partyopening').html('<b>'+data['currency_abbreviation']+'</b>');
                                        }

                                    })
             });


          });
  </script>
