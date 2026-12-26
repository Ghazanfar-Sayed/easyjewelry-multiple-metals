{{-- Port of dailyreport.php (dashboard.php required this file, so /dashboard renders it too) --}}
@extends('layouts.app')

@section('content')
  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Report</h1>
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">Daily Report</h3>
          <h3 class="card-title" style="float:right"><b>{{ date("d/M/Y", strtotime($fromdate)) }}</b></h3>

        </div>
        <div class="card-body">


        <div class="daterangefilter">

        <div class="row">

        <div class="col-md-6">

        </div>

        <div class="col-md-5">
        <div class="input-group">
            <div class="input-group-prepend">
                    <span class="input-group-text"><b>Date</b></span>
                </div>
                <input type="text" class="form-control"  id="fromdate" value="{{ date("d/m/Y", strtotime($fromdate)) }}"  autocomplete="off" placeholder="dd/mm/yyyy" required>
                <div class="input-group-prepend">
                    <span class="input-group-text"><i class="fas fa-calendar" style="color:black"></i></span>
                </div>

        </div>
        </div>

        <div class="col-md-1">
            <button type="button" class="btn btn-warning" style="width:100%" id="filterbydate">Filter</button>
        </div>


        </div>
        </div>

        </br>
        </br>
        </br>




        <h4>Sales<i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                    <th >Invoice #</th>
                    <th >Party</th>
                    <th >Gross Weight</th>
                    <th>Items</th>
                    <th>Amount</th>
                    <th>Balance</th>
                    <th>Print</th>
                    <th>View</th>
                    <th>Edit</th>



                </tr>



                @foreach ($sales as $s)
                @php($rowinvoice = $s['row'])
                <tr>
                        <td><b>{{ $rowinvoice->id }}</b></td>
                        <td><b>{{ $s['partyname'] }}{!! $s['typebadge'] !!}</b></td>
                        <td>@if ($s['gweight_html'] !== null){!! $s['gweight_html'] !!}@else{{ number_format((float) $rowinvoice->totalgweight, $weight_accuracy) }} <b>g</b>@endif</td>
                        <td>{{ $s['items'] }}</td>
                        <td>{{ number_format((float) $rowinvoice->total, $amount_accuracy) }} <b>{{ $s['currencyabb'] }}</b></td>
                        <th>{{ number_format($s['balance'], $amount_accuracy) }} <b>{{ $s['currencyabb'] }}</b></th>
                        <td>
                            <a type="button" href="{{ url('/invoice?id='.$rowinvoice->id) }}"   class="btn btn-success btnprintviewinvoice" style="width:100%" ><i  style="color:#ffffff" class="fas fa-print"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/viewinvoice?id='.$rowinvoice->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowinvoice))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editinvoice?id='.$rowinvoice->id) }}"   class="btn btn-warning btneditviewinvoice" style="width:100%" ><i  style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                            </td>
                </tr>
                @endforeach




                 <tr>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th>@if ($salestotalgweighthtml !== null){!! $salestotalgweighthtml !!}@else{{ number_format($salestotalgweight, $weight_accuracy) }} <b>g</b>@endif</th>
                <th colspan="1"></th>

                <th>{{ number_format($salestotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th colspan="1"></th>
                <th colspan="1"></th><th colspan="1"></th><th colspan="1"></th>

                </tr>



                  </tbody>

        </table>

        </br>
                  </br>
                  </br>

        <h4>Received  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >
        <tbody>


                <tr>
                    <th >Party</th>
                    <th>Transaction Ref</th>
                    <th >Method</th>
                    <th >Bank</th>

                    <th>Amount</th>


                    <th>View</th>
                    <th>Edit</th>
                </tr>


                @foreach ($received as $r)
                @php($rowpayment = $r['row'])
                <tr>
                        <td><b>{{ $r['partyname'] }}</b></td>
                        <td>{{ $rowpayment->transactionrefnumber }}</td>

                        <td>{{ $r['method'] }}</td>
                                                <td>{{ $r['bankname'] }}</td>


                        <td>{{ number_format((float) ($r['amount'] ?? $rowpayment->amount), $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewtransactionc?id='.$rowpayment->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/edittransactionc?id='.$rowpayment->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach


                 <tr>
                <th colspan="1"></th>
                <th></th>
                <td></td>
                                <td></td>

                <th>{{ number_format($receivedtotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>


            </tbody>



        </table>



                  </br>
                  </br>
                  </br>

        <h4>Purchases  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Bill #</th>
                    <th >Party</th>
                    <th >Gross Weight</th>
                    <th>Items</th>
                    <th>Amount</th>

                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($purchases as $p)
                @php($rowbill = $p['row'])
                <tr>
                        <td><b>{{ $rowbill->id }}</b></td>
                        <td><b>{{ $p['partyname'] }}</b></td>
                        <td>@if ($p['gweight_html'] !== null){!! $p['gweight_html'] !!}@else{{ number_format((float) $rowbill->totalgweight, $weight_accuracy) }} <b>g</b>@endif</td>
                        <td>{{ $p['items'] }}</td>
                        <td>{{ number_format((float) $rowbill->total, $amount_accuracy) }} <b>{{ $p['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewbill?id='.$rowbill->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowbill))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editbill?id='.$rowbill->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                            </td>
                        </tr>
                @endforeach





                 <tr>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th>@if ($purchasetotalgweighthtml !== null){!! $purchasetotalgweighthtml !!}@else{{ number_format($purchasetotalgweight, $weight_accuracy) }} <b>g</b>@endif</th>
                <th colspan="1"></th>
                <th>{{ number_format($purchasetotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>



        </table>

        </br>
        </br>
        </br>


        <h4>Paid  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>

                    <th >Party</th>
                    <th>Transaction Ref</th>
                    <th >Method</th>
                    <th >Bank</th>

                    <th>Amount</th>


                    <th>View</th>
                    <th>Edit</th>
                </tr>

                @foreach ($paid as $r)
                @php($rowpayment = $r['row'])
                <tr>
                        <td><b>{{ $r['partyname'] }}</b></td>
                        <td>{{ $rowpayment->transactionrefnumber }}</td>
                        <td>{{ $r['method'] }}</td>
                                                <td>{{ $r['bankname'] }}</td>

                        <td>{{ number_format((float) ($r['amount'] ?? $rowpayment->amount), $amount_accuracy) }} <b>{{ $r['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewtransactionc?id='.$rowpayment->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/edittransactionc?id='.$rowpayment->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach



                 <tr>
                <th colspan="1"></th>
                <th></th>
                <th></th>
                                <th></th>

                <th>{{ number_format($paidtotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>




        </table>





        </br>
        </br>
        </br>



        <h4>Sales Returns  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Sales Return #</th>
                    <th >Party</th>
                    <th >Gross Weight</th>
                    <th>Items</th>
                    <th>Amount</th>

                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($salesreturns as $p)
                @php($rowsalesreturn = $p['row'])
                <tr>
                        <td><b>{{ $rowsalesreturn->id }}</b></td>
                        <td><b>{{ $p['partyname'] }}</b></td>
                        <td>@if ($p['gweight_html'] !== null){!! $p['gweight_html'] !!}@else{{ number_format((float) $rowsalesreturn->totalgweight, $weight_accuracy) }} <b>g</b>@endif</td>
                        <td>{{ $p['items'] }}</td>
                        <td>{{ number_format((float) $rowsalesreturn->total, $amount_accuracy) }} <b>{{ $p['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewsalesreturn?id='.$rowsalesreturn->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowsalesreturn))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editsalesreturn?id='.$rowsalesreturn->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                            </td>
                        </tr>
                @endforeach





                 <tr>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th>@if ($salesreturntotalgweighthtml !== null){!! $salesreturntotalgweighthtml !!}@else{{ number_format($salesreturntotalgweight, $weight_accuracy) }} <b>g</b>@endif</th>
                <th colspan="1"></th>
                <th>{{ number_format($salesreturntotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>



        </table>

        </br>
        </br>
        </br>

        <h4>Purchase Returns  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Purchase Return #</th>
                    <th >Party</th>
                    <th >Gross Weight</th>
                    <th>Items</th>
                    <th>Amount</th>

                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($purchasereturns as $p)
                @php($rowpurchasereturn = $p['row'])
                <tr>
                        <td><b>{{ $rowpurchasereturn->id }}</b></td>
                        <td><b>{{ $p['partyname'] }}</b></td>
                        <td>@if ($p['gweight_html'] !== null){!! $p['gweight_html'] !!}@else{{ number_format((float) $rowpurchasereturn->totalgweight, $weight_accuracy) }} <b>g</b>@endif</td>
                        <td>{{ $p['items'] }}</td>
                        <td>{{ number_format((float) $rowpurchasereturn->total, $amount_accuracy) }} <b>{{ $p['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewpurchasereturn?id='.$rowpurchasereturn->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowpurchasereturn))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editpurchasereturn?id='.$rowpurchasereturn->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                            </td>
                        </tr>
                @endforeach





                 <tr>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th>@if ($purchasereturntotalgweighthtml !== null){!! $purchasereturntotalgweighthtml !!}@else{{ number_format($purchasereturntotalgweight, $weight_accuracy) }} <b>g</b>@endif</th>
                <th colspan="1"></th>
                <th>{{ number_format($purchasereturntotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>



        </table>

        </br>
        </br>
        </br>


        <h4>Cheques  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Cheque #</th>
                    <th >Paid from</th>
                    <th >Memo</th>
                    <th>Amount</th>

                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($cheques as $c)
                @php($rowexpense = $c['row'])
                <tr>
                        <td><b>{{ $rowexpense->id }}</b></td>
                        <td><b>{{ $c['accountname'] }}</b></td>
                        <td>{{ $rowexpense->memo }}</td>
                        <td>{{ number_format((float) $rowexpense->total, $amount_accuracy) }} <b>{{ $c['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewexpense?id='.$rowexpense->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            @if (\App\Support\PostedDocument::rowPosted($rowexpense))<span class="btn btn-secondary disabled" style="width:100%" title="Posted for e-invoicing: final, it cannot be changed">POSTED</span>@else<a type="button" href="{{ url('/editexpense?id='.$rowexpense->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>@endif
                            </td>
                        </tr>
                @endforeach





                 <tr>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th>{{ number_format($chequetotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>



        </table>

        </br>
        </br>
        </br>

        {{-- Income Debit / Credit (port-era): the total is signed as the party moves, a Credit party document minus --}}
        <h4>Income Debit / Credit  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>

        <table class="table table-bordered tabledailyreport" width="100%" >
        <tbody>
                <tr>
                    <th>Number</th>
                    <th>Party</th>
                    <th>Type</th>
                    <th>Reference / Memo</th>
                    <th>Amount</th>
                    <th>View</th>
                </tr>
                @foreach ($incomes as $income)
                <tr>
                        <td><b>{{ $income['number'] }}</b></td>
                        <td><b>{{ $income['partyname'] }}</b></td>
                        <td>{{ $income['type'] }}</td>
                        <td>{{ $income['memo'] }}</td>
                        <td>{{ number_format((float) $income['row']->total, $amount_accuracy) }} <b>{{ $income['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ \App\Support\IncomeLedger::classicUrl($income['row']->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                        </td>
                </tr>
                @endforeach
                <tr>
                <th colspan="4"></th>
                <th>{{ number_format($incometotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th>
                </tr>
          </tbody>
        </table>

        </br>
        </br>
        </br>

        <h4>Journals  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Journal #</th>
                    <th >From</th>
                    <th >To</th>
                    <th >Memo</th>
                    <th>Amount</th>

                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($journals as $j)
                @php($rowjournal = $j['row'])
                <tr>
                        <td><b>{{ $rowjournal->id }}</b></td>
                        <td>{!! $j['from_account'] !!}</td>
                        <td>{!! $j['to_account'] !!}</td>
                        <td>{{ $rowjournal->memo }}</td>
                        <td>{{ number_format((float) $rowjournal->amount, $amount_accuracy) }} <b>{{ $j['currencyabb'] }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewjournal?id='.$rowjournal->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/editjournal?id='.$rowjournal->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach





                 <tr>
                <th colspan="1"></th>
                <th colspan="1"></th>
                <th colspan="1"></th>
                                <th colspan="1"></th>

                <th>{{ number_format($journaltotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>



        </table>

        </br>
        </br>
        </br>


        <h4>Bank Transfer  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Transfer #</th>
                    <th >From</th>
                    <th >Amount</th>
                    <th>To</th>
                    <th >Amount</th>

                    <th >Memo</th>

                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($transfers as $t)
                @php($rowtransfer = $t['row'])
                <tr>
                        <td><b>{{ $rowtransfer->id }}</b></td>
                        <td>{{ $t['fromname'] }}</td>
                        <td>{{ number_format((float) $rowtransfer->amount, $amount_accuracy) }} <b>{{ $t['currencyabb'] }}</b></td>
                        <td>{{ $t['toname'] }}</td>
                        <td>{{ number_format((float) $rowtransfer->to_amount, $amount_accuracy) }} <b>{{ $t['currencyabb'] }}</b></td>
                        <td>{{ $rowtransfer->memo }}</td>
                        <td>
                            <a type="button" href="{{ url('/viewtransferbt?id='.$rowtransfer->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/edittransferbt?id='.$rowtransfer->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach







          </tbody>



        </table>

        </br>
        </br>
        </br>

        <h4>Exchanges  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Exchange #</th>
                  <th>Out G.Weight (g)</th>

                  <th>In G.Weight (g)</th>

                    <th>Out P.Weight (g)</th>

                    <th>In P.Weight (g)</th>


                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($exchanges as $e)
                @php($rowmetalexchange = $e['row'])
                <tr>
                        <td><b>{{ $rowmetalexchange->id }}</b></td>
                                                                        <td>@if ($e['tgweightout_html'] !== null){!! $e['tgweightout_html'] !!}@else{{ number_format($e['tgweightout'], $weight_accuracy) }} <b>g</b>@endif</td>

                        <td>@if ($e['tgweightin_html'] !== null){!! $e['tgweightin_html'] !!}@else{{ number_format($e['tgweightin'], $weight_accuracy) }} <b>g</b>@endif</td>
                                                                        <td>@if ($e['tpweightout_html'] !== null){!! $e['tpweightout_html'] !!}@else{{ number_format($e['tpweightout'], $weight_accuracy) }} <b>g</b>@endif</td>


                        <td>@if ($e['tpweightin_html'] !== null){!! $e['tpweightin_html'] !!}@else{{ number_format($e['tpweightin'], $weight_accuracy) }} <b>g</b>@endif</td>


                        <td>
                            <a type="button" href="{{ url('/viewexchangemetal?id='.$rowmetalexchange->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/editexchangemetal?id='.$rowmetalexchange->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach







          </tbody>



        </table>

        </br>
        </br>
        </br>

        <h4>Metal Transactions  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >
        <tbody>


                <tr>
                <th >Type</th>
                    <th >Party</th>
                    <th >To Party</th>
                    <th>Transaction Ref</th>
                    <th>G.Weight(g)</th>
                    <th>P.Weight(g)</th>


                    <th>View</th>
                    <th>Edit</th>
                </tr>


                @foreach ($metaltransactions as $m)
                @php($rowpayment = $m['row'])
                <tr>
                        <td><b>{!! $m['type'] !!}</b></td>
                        <td><b>{{ $m['partyname'] }}</b></td>
                        <td><b>{{ $m['to_party'] }}</b></td>
                        <td>{{ $rowpayment->transactionrefnumber }}</td>
                           <td>@if ($m['tgweight_html'] !== null){!! $m['tgweight_html'] !!}@else{{ number_format($m['tgweight'], $weight_accuracy) }} <b>g</b>@endif</td>
                            <td>@if ($m['tpweight_html'] !== null){!! $m['tpweight_html'] !!}@else{{ number_format($m['tpweight'], $weight_accuracy) }} <b>g</b>@endif</td>


                        <td>
                            <a type="button" href="{{ url('/viewtransactionm?id='.$rowpayment->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/edittransactionm?id='.$rowpayment->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach




            </tbody>



        </table>



                  </br>
                  </br>
                  </br>

                   <h4>Fixings  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th >Fixing #</th>
                  <th>Type</th>
                  <th>Party</th>
                  <th>P.Weight (g)</th>
                  <th>Amount</th>
                    <th>View</th>
                    <th>Edit</th>
                </tr>



                @foreach ($fixings as $f)
                @php($rowfixing = $f['row'])
                <tr>
                        <td><b>{{ $rowfixing->id }}</b></td>
                        <td><b>{{ $f['type'] }}</b></td>
                        <td><b>{{ $f['partyname'] }}</b></td>
                        <td>@if ($f['pweight_html'] !== null){!! $f['pweight_html'] !!}@else{{ number_format((float) $rowfixing->pweight, $weight_accuracy) }} <b>g</b>@endif</td>
                        <td>{{ number_format((float) $rowfixing->amount, $amount_accuracy) }} <b>{{ $f['currencyabb'] }}</b></td>

                        <td>
                            <a type="button" href="{{ url('/viewfixing?id='.$rowfixing->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            <a type="button" href="{{ url('/editfixing?id='.$rowfixing->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            </td>
                        </tr>
                @endforeach







          </tbody>
          <tfoot>
            <tr>
              <th colspan="3"></th>
              <th>@if ($fixingtotalquanityhtml !== null){!! $fixingtotalquanityhtml !!}@else{{ number_format($fixingtotalquanity, $weight_accuracy)." g" }}@endif</th>
              <th>{{ number_format($fixingtotalamount, $amount_accuracy)." ".$basecurrencyabb }}</th>
              <th></th><th></th>
            </tr>
          </tfoot>


        </table>

        </br>
        </br>
        </br>

        {{-- port-era section (no legacy counterpart): totals add up posted revaluations only --}}
        <h4>Metal Revaluations  <i class="fas fa-chevron-circle-right" style="color:red"></i></h4>
        </br>


        <table class="table table-bordered tabledailyreport" id="table" width="100%" >

        <tbody>
                <tr>
                  <th>Revaluation #</th>
                  <th>Reference</th>
                  <th>Status</th>
                  <th>Rows</th>
                  <th>Weight difference</th>
                  <th>Amount difference</th>
                  <th>View</th>
                  <th>Edit</th>
                </tr>

                @foreach ($revaluations as $rv)
                @php($rowrevaluation = $rv['row'])
                <tr>
                        <td><b>{{ $rowrevaluation->id }}</b></td>
                        <td>{{ $rowrevaluation->reference }}</td>
                        <td>
                          @if ($rv['posted'])
                            <span class="badge badge-success">Posted</span>
                          @else
                            <span class="badge badge-warning">Draft</span>
                          @endif
                        </td>
                        <td>{{ (int) $rowrevaluation->line_count }}</td>
                        <td>@if ($rv['weight_html'] !== null){!! $rv['weight_html'] !!}@else{{ number_format((float) $rowrevaluation->weight_difference, $weight_accuracy) }} <b>g</b>@endif</td>
                        <td>{{ number_format((float) $rowrevaluation->amount_difference, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></td>
                        <td>
                            <a type="button" href="{{ url('/viewmetalrevaluation?id='.$rowrevaluation->id) }}" class="btn btn-primary" style="width:100%"><i style="color:#ffffff" class="fas fa-eye"></i></a>
                            </td>
                        <td>
                            {{-- only a draft can be edited: a posted revaluation is immutable --}}
                            @if ($rv['posted'])
                            <button type="button" class="btn btn-warning" style="width:100%" disabled title="A posted revaluation cannot be edited — enter a new one to correct it"><i style="color:#ffffff" class="fas fa-edit"></i></button>
                            @else
                            <a type="button" href="{{ url('/metalrevaluation?id='.$rowrevaluation->id) }}" class="btn btn-warning" style="width:100%"><i style="color:#ffffff" class="fas fa-edit"></i></a>
                            @endif
                            </td>
                </tr>
                @endforeach

                 <tr>
                <th></th><th></th><th></th>
                <th>Posted</th>
                <th>@if ($revaluationtotalweighthtml !== null){!! $revaluationtotalweighthtml !!}@else{{ number_format($revaluationtotalweight, $weight_accuracy) }} <b>g</b>@endif</th>
                <th>{{ number_format($revaluationtotalamount, $amount_accuracy) }} <b>{{ $basecurrencyabb }}</b></th>
                <th></th><th></th>
                </tr>

          </tbody>

        </table>

        </br>
        </br>
        </br>















        </div>
        <!-- /.card-body -->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->
@endsection

@push('scripts')
<script>
$(document).ready (function (){

  var branch = "{{ $branch }}";

  if(branch == "branch"){
    $("#branch").val(0);
  }else{
    $("#branch").val(branch);
  }

  $('#fromdate').datepicker({
       todayBtn: "linked",
       autoclose: true,
       todayHighlight: true,
       format: 'dd/mm/yyyy'

   })

   $("#filterbydate").on("click", function () {

window.location = window.location.pathname+"?fromdate="+$('#fromdate').val();

});

  // The chosen date applies to this load only: drop ?fromdate from the address bar so a
  // browser refresh (or a bookmark of the page) opens on today's date again.
  if (window.history && window.history.replaceState) {
    var dailyreporturl = new URL(window.location.href);
    if (dailyreporturl.searchParams.has('fromdate')) {
      dailyreporturl.searchParams.delete('fromdate');
      window.history.replaceState(window.history.state, '', dailyreporturl.pathname + dailyreporturl.search + dailyreporturl.hash);
    }
  }


    var table = $('.tabledailyreport').DataTable( {
        "scrollX": true,
        paging : false,
        sort : false,
        info: false,
        searching: false,
    });





});
</script>
@endpush
