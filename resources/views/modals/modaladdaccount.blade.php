{{-- Port of modals/modaladdaccount.php (POST handler: Modals\ModaladdaccountController) --}}
@php($sessionbranchid = \App\Support\Legacy::branch())
<form type="action" method="post" action="{{ url('/modals/modaladdaccount') }}">
@csrf
<div class="modal fade" id="addaccountmodal" tabindex="-1" role="dialog" aria-labelledby="myModalLabel"
  aria-hidden="true">

  <!-- Change class .modal-sm to change the size of the modal -->
  <div class="modal-dialog modal-notify modal-lg success modal-dialog-scrollable" role="document">


    <div class="modal-content">
      <div class="modal-header">
      <i class="fas fa-university fa-3x" style="color:white"></i>
        <h4 class="modal-title w-100" style="float:center"id="myModalLabel"></h4>
        <button type="button" class="close btn-danger" data-dismiss="modal" aria-label="Close">
          <span aria-hidden="true" style="color:red;">&times;</span>
        </button>
      </div>
      <div class="modal-body">

      <h3 style="text-align:center"><b>Add Account</b></h3>

        <div class="row">

        <div class="col-md-6">

            <label>Name</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                      <div class="input-group">
                        <input type="text" class="form-control" name="nameaddaccount" id="nameaddaccount"  autocomplete="off" required>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-signature" style="color:black"></i></span>
                        </div>
                </div>

        </div>

        <div class="col-md-6">

            <label>Type</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
            <button class="btn btn-success" type="button" style="float:right" data-toggle="modal" data-target="#addsubaccountmodal"><i   class="fas fa-plus"></i></button>

                      <div class="input-group">

                      <select  class="form-control typeaddaccount" name="typeaddaccount" id="typeaddaccount"  autocomplete="off" required>
                          <option value=""  selected disabled>Select Type</option>
                          <option value="1">Bank</option>
                          <option value="2">Expense</option>
                          <option value="4">Other Income</option>
                          <option value="5">Liability</option>
                          <option value="6">Current Asset</option>
                          <option value="7">Fixed/Deposits Asset</option>
                          <option value="8">Long Term Liability</option>
                          <option value="9">Loan</option>
                          <option value="10">Opening Balance Equities</option>

                          <option value="" disabled>----------</option>
                          @foreach (\Illuminate\Support\Facades\DB::table('tbl_subaccount')->get() as $rowsubcategory)
                            <option value="{{ $rowsubcategory->type }}-{{ $rowsubcategory->id }}" >{{ accounttypename($rowsubcategory->type) }} &gt; {{ $rowsubcategory->name }}</option>
                          @endforeach

                      </select>

                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-text-height" style="color:black"></i></span>
                        </div>
                </div>

      </div>
          </div>


          <label>Description</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                <div class="input-group">
                  <textarea  class="form-control" name="descriptionaddaccount" id="descriptionaddaccount"  autocomplete="off" style="height:100px" ></textarea>
                  <div class="input-group-append">
                    <span class="input-group-text"><i class="fas fa-info" style="color:black"></i></span>
                  </div>
          </div>
          <br>


          <div class="row">

                <div class="col-md-6">

                <label>Currency</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>

                <div class="input-group">
                        <select  class="form-control" name="currencyaddaccount" id="currencyaddaccount"   required>
                        <option value="" disabled selected>Select Currency</option>
                            {!! fetchselectoption('tbl_currency', 'id', 'currency_abbreviation') !!}
                        </select>
                        <div class="input-group-append">
                          <span class="input-group-text"><i class="fas fa-money-check-alt" style="color:black"></i></span>
                        </div>
                </div>

                </div>

                <div class="col-md-6">

                  <label>Branch</label>   <i class="fas fa-chevron-circle-right" style="color:red"></i>
                              <div class="input-group">
                                <select  class="form-control branchaddaccount"  name="branchaddaccount" id="branchaddaccount"  autocomplete="off"   required>
                                  <option value="" disabled selected>Select Branch</option>
                                  @if ($sessionbranchid == 0)
                                    {!! fetchselectoption('tbl_branch', 'id', 'name') !!}
                                  @else
                                    <option value="{{ $sessionbranchid }}" selected>{{ fetchbranchname($sessionbranchid) }}</option>
                                  @endif
                                    </select>
                                <div class="input-group-append">
                                  <span class="input-group-text"><i class="fas fa-store-alt" style="color:black"></i></span>
                                </div>
                        </div>



                </div>


                </div>



      </div>
      <div class="modal-footer">

      <button type="submit" class="btn btn-success btn-flat" id="saveaddaccount" name="saveaddaccount" value="saveaddaccount">Save</button>

      </div>
    </div>
  </div>
  </div>
  </form>
