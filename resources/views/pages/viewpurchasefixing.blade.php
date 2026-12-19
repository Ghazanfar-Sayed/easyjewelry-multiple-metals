{{-- Read-only view of a Purchase Fixing voucher (new, no legacy file) --}}
@extends('layouts.app')
{{-- the global view composer overwrites $branch with the session branch; restore the page's branch --}}
@php($branch = $pagebranch)

@section('content')

  <!-- Content Wrapper. Contains page content -->
  <div class="content-wrapper">
    <!-- Content Header (Page header) -->
    <section class="content-header">
      <div class="container-fluid">
        <div class="row mb-2">
          <div class="col-sm-6">
            <h1>Fixing &amp; Premium {{ $number }}</h1>
          </div>
          <div class="col-sm-6 text-right">
            @if (\App\Support\LegacyAccess::can('purchase_fixing.print'))
            <a type="button" class="btn btn-success btn-flat" href="{{ url('/purchasefixingprint?id='.$id) }}" target="_blank"><i class="fas fa-print"></i> Print</a>
            @endif
            {{-- the Purchase / Sales Fixing Hedge Voucher of the fixing the voucher raised (with its stones) --}}
            @php($pfFixingId = \App\Support\PurchaseFixingHedge::fixingId((int) $id))
            @if ($pfFixingId !== null && \App\Support\HedgeFixingVoucher::canPrint('fixing'))
            <a type="button" class="btn btn-default btn-flat" href="{{ \App\Support\HedgeFixingVoucher::classicUrl('fixing', $pfFixingId) }}" target="_blank"><i class="fas fa-file-alt"></i> Hedge Voucher</a>
            @endif
          </div>
        </div>
      </div><!-- /.container-fluid -->
    </section>

    <!-- Main content -->
    <section class="content">

      <!-- Default box -->
      <div class="card">
        <div class="card-header">
          <div class="row">
            <div class="col-md-2">
              <h3 class="card-title">View Fixing &amp; Premium</h3>
            </div>
            <div class="col-md-8">
            </div>
            <div class="col-md-2">
              <h3 class="card-title" style="float:right"><b><span class="branchnamepurchasefixing">{{ fetchbranchname($branch) }}</span></b></h3>
            </div>
          </div>
        </div>

        @include('pages.partials.purchasefixing-form', ['pfMode' => 'view'])

        <div class="card-footer">
        <a type="button" class="btn btn-warning btn-flat" href="{{ url('/editpurchasefixing?id='.$id) }}" style="float:right"><i class="fas fa-edit"></i> Edit</a>

        </div>
        <!-- /.card-footer-->

      </div>
      <!-- /.card -->

    </section>
    <!-- /.content -->
  </div>
  <!-- /.content-wrapper -->

@endsection
