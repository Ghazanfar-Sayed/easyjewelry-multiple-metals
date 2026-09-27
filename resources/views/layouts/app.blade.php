{{--
  Port of includes/header.php + includes/footer.php: the AdminLTE shell
  (navbar, sidebar menu, global modals, shared scripts) every authenticated
  page is rendered inside.

  Pages: @extends('layouts.app') and put their <div class="content-wrapper">
  in @section('content'); page scripts go in @push('scripts').
--}}
@php
    $rowuser = auth()->user();
    $role = (int) $rowuser->role;
    $visibleBranches = \App\Support\Legacy::visibleBranches();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title> Portal | {{ $company_name }} </title>
  @include('partials.cdns')
  <style>
  i{
    color:white;
  }
  .usernotes{
    width: 100%;
    height: 500px;
    background-color:yellow;
    border-radius: 25px;
  }
  a[disabled]{
     pointer-events:none;
     opacity:0.6;
  }
  #loader {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    width: 100%;
    background: rgba(0,0,0,0.75) url({{ asset('assets/loading.gif') }}) no-repeat center center;
    z-index: 10000;
  }
  </style>
  @stack('head')
</head>
<body class="hold-transition sidebar-mini layout-footer-fixed layout-fixed">

<!-- Site wrapper -->
<div class="wrapper">

@include('partials.preloader')

  <!-- Navbar -->
  <nav class="main-header navbar navbar-expand navbar-white navbar-light">
    <!-- Left navbar links -->
    <ul class="navbar-nav">
      <li class="nav-item">
        <a class="nav-link" data-widget="pushmenu"  role="button"><i class="fas fa-bars"></i></a>
      </li>
    </ul>

    <!-- Right navbar links -->
    <ul class="navbar-nav ml-auto">

    <div class="input-group" style="margin-right:1%">
      <input type="text" class="form-control autonumericexchangeratemetal_rate" name="actual_metal_rate" id="actual_metal_rate" placeholder="Rate"   autocomplete="off" value="{{ fetchactualgoldrate() }}" required>
      <div class="input-group-append">
        <span class="input-group-text"><b>$</b></span>
      </div>
    </div>

      <div class="input-group">
        <input type="text" class="form-control autonumericexchangeratemetal_rate" name="metal_rate" id="metal_rate" placeholder="Rate"   autocomplete="off" value="{{ (fetchgoldrate() / 31.1035) * 3.674 * 0.92 }}" required>
        <div class="input-group-append">
          <span class="input-group-text"><b>22K g/AED</b></span>
        </div>
      </div>

    <li class="nav-item">
      <a class="nav-link" href="{{ url('/admin') }}" title="Switch to the new UI"><i class="fas fa-rocket fa-2x"></i></a>
    </li>

    <li class="nav-item">
      <a class="nav-link" role="button"  data-toggle="modal" data-target="#suggestpricemodal2" >
      <i class="fas fa-calculator fa-2x" >S</i>
      </a>
    </li>

    <li class="nav-item dropdown">
        <a class="nav-link" data-toggle="dropdown" >
          <i style ="color:white"class="far fa-clipboard fa-2x"></i>
        </a>
        <div  class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
        <span class="dropdown-item dropdown-header">Notes</span>
        <textarea class="usernotes">{{ $rowuser->notes }}</textarea>
        </div>
      </li>

    <li class="nav-item dropdown">
        <a class="nav-link" data-toggle="dropdown" >
          <i style ="color:white"class="far fa-user fa-2x "></i>
          <span class="badge badge-success navbar-badge">.</span>
        </a>
        <div  class="dropdown-menu dropdown-menu-lg dropdown-menu-right">
        <span class="dropdown-item dropdown-header">Online Users</span>
        <div class="onlineusersdiv"></div>
        </div>
    </li>

    <li class="nav-item">
        <a class="nav-link" role="button" >
        <input type="color" id="color-picker" style="display:none" value="{{ $rowuser->color }}">
        <i class="fas fa-fill-drip fa-2x" onclick="$('#color-picker').click();"></i>
        </a>
      </li>

      <li class="nav-item dropdown user-menu">
        <a  class="nav-link dropdown-toggle" data-toggle="dropdown" aria-expanded="false">
          <img src="{{ fetchdp($rowuser->userid) }}" class="user-image img-circle elevation-2">
          <span class="d-none d-md-inline" style="color:white">{{ $rowuser->username }}</span>
        </a>
        <ul class="dropdown-menu dropdown-menu-lg dropdown-menu-right" style="left: inherit; right: 0px;">
          <!-- User image -->
          <li class="user-header" >
            <img src="{{ fetchdp($rowuser->userid) }}" class="img-circle elevation-2" ><br>
            <button type="button" class="btn btn-warning btn-sm" data-toggle="modal" data-target="#changedisplaypicturemodal"><i  style="color:#ffffff" class="fas fa-edit"></i></button>
            <p style="color:white">
            {{ $rowuser->username }}
            </p>
          </li>
          <!-- Menu Footer-->
          <li class="user-footer">
            <a data-toggle="modal" data-target="#changepasswordmodal" class="btn btn-default btn-flat">Change Password</a>
            <a href="{{ url('/signout') }}" class="btn btn-default btn-flat float-right">Sign out</a>
          </li>
        </ul>
      </li>

    </ul>
  </nav>
  <!-- /.navbar -->

  <!-- Main Sidebar Container -->
  <aside class="main-sidebar sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="{{ url('/dashboard') }}" class="brand-link">
      <img src="{{ asset('assets/logo/'.$logopicid.'.png') }}" class="brand-image img-circle elevation-3" style="opacity: .8">
      <span class="brand-text font-weight-light"> {{ $company_name }}</span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
      <!-- Sidebar user (optional) -->
      <div class="user-panel mt-3 pb-3 mb-3 d-flex">
        <div class="image">
          <img src="{{ fetchdp($rowuser->userid) }}" class="img-circle elevation-2" alt="User Image">
        </div>
        <div class="info">
          <a  class="d-block" style="color:white">{{ $rowuser->username }}</a>
        </div>
      </div>

      <!-- SidebarSearch Form -->
      <div class="form-inline">
        <div class="input-group" data-widget="sidebar-search" >
          <input class="form-control form-control-sidebar" type="search" placeholder="Search" aria-label="Search" style="background-color:white;color:black">
          <div class="input-group-append">
            <button class="btn btn-sidebar" style="background-color:white;">
              <i class="fas fa-search fa-fw" style="color:red;"></i>
            </button>
          </div>
        </div>
      </div>

      <!-- Sidebar Menu -->
      <nav class="mt-2">
        <ul class="nav nav-pills nav-sidebar flex-column nav-child-indent" data-widget="treeview" role="menu" data-accordion="false">

        @if ($role == 1 || $role == 2)
          @if ($role == 1)
              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/dailyreport') }}">
                  <i class="nav-icon fas fa-tachometer-alt"></i>
                  <p>Daily Report</p>
                </a>
              </li>

              @foreach ($visibleBranches as $i => $branchRow)
              <li class="nav-item" >
                <a href="{{ url('/branch?branch='.$branchRow->id) }}" class="nav-link">
                  <span class="nav-icon badge bg-danger ms-2">{{ $i + 1 }}</span>
                  <p>{{ $branchRow->name }}</p>
                </a>
              </li>
              @endforeach
          @endif

          @if ($role == 1)
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-chart-line"></i>
                  <p>Trading<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#openpositionmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Open Position</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewpositions') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Positions</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-clipboard-check"></i>
                      <p>Reports<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a  href="{{ url('/closedpositions') }}"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Closed Positions</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-money-check"></i>
                  <p>Scheme<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/createscheme'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Create Scheme</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewschemes') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Schemes</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item"  >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-file-invoice-dollar"></i>
                  <p>Loan<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/dashboardloan') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Dashboard</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/enterloan') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Loan </p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewloans') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Loans</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-clipboard-check"></i>
                      <p>Reports<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a  href="{{ url('/closedloans') }}"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Closed Loans</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                </ul>
              </li>
          @endif

          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-cash-register"></i>
              <p>Metal Sales<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a href="{{ url('/createinvoice'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Create Invoice</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/createinvoicewholesale'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p><font size="-1">Create Invoice Wholesale</font></p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/viewinvoices') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Invoices</p>
                </a>
              </li>
              @if ($role == 1)
              <li class="nav-item">
                <a href="{{ url('/invoiceaudit') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Invoice Audit Log</p>
                </a>
              </li>
              @endif
            </ul>
          </li>

          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-arrow-left"></i>
              <p>Metal Sales Return<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a href="{{ url('/entersalesreturn'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Sales Return</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/viewsalesreturns') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Sales Returns</p>
                </a>
              </li>
            </ul>
          </li>

          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-shopping-basket"></i>
              <p>Metal Purchases<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a href="{{ url('/enterbill'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Bill</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/enterbillwholesale'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Bill Wholesale</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/viewbills') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Bills</p>
                </a>
              </li>
            </ul>
          </li>

          @if ($role == 1)
              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-bookmark"></i>
                  <p>Metal Layaway<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#enterlayawaymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Layaway </p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewlayaways') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Layaways</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-arrow-left"></i>
                  <p>Metal Purchase Return<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/enterpurchasereturn'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Purchase Return</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewpurchasereturns') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Purchase Returns</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-exchange-alt"></i>
                  <p>Metal Transfers<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#transfermetlamodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Transfer Metal</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#transfermetalmultiplemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Multiple Transfer Metal</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewtransfersmt') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Transfers</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-random"></i>
                  <p>Metal Exchanges<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/exchangemetal'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Exchange Metal</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewexchangesem') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View  Exchanges</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-map-pin"></i>
                  <p>Inventory Locations<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#changelocationmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Change Location</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addlocationmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Location</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewlocations') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View  Locations</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-gem"></i>
                  <p>Metal Items<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#additemmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Item</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewitems') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View  Items</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-toolbox"></i>
                  <p>Metal Fixings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/fixmetal'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Fix Metal</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewfixings') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Fixings</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/salesfixings') }}">
                  <i class="nav-icon fas fa-info"></i>
                  <p>Sales Fixings<i class="right fas fa-angle-left"></i></p>
                </a>
              </li>

              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/salesfixings3') }}">
                  <i class="nav-icon fas fa-info"></i>
                  <p>Sales Fixings 1<i class="right fas fa-angle-left"></i></p>
                </a>
              </li>

              <li class="nav-item">
                <a  class="nav-link" href="{{ url('/viewbarcodes') }}">
                  <i class="nav-icon fas fa-barcode"></i>
                  <p>Metal Barcodes<i class="right fas fa-angle-left"></i></p>
                </a>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clipboard-check"></i>
                  <p>Metal Stocktakings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/newstocktaking'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>New Stocktaking</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewstocktakings') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Stocktakings</p>
                    </a>
                  </li>
                </ul>
              </li>
          @endif

          <li class="nav-item" >
            <a  class="nav-link">
              <i class="nav-icon fas fa-coins"></i>
              <p>Metal Transactions<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a href="{{ url('/entertransactionm'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Transaction</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/viewtransactionsm') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Transactions</p>
                </a>
              </li>
            </ul>
          </li>

          <li class="nav-item" >
            <a  class="nav-link">
              <i class="nav-icon fas fa-money-bill-wave"></i>
              <p>Currency Transactions<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a href="{{ url('/entertransactionc'.$branchgetid) }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Enter Transaction</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/viewtransactionsc') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Transactions</p>
                </a>
              </li>
            </ul>
          </li>

          @if ($role == 1)
              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clipboard-list"></i>
                  <p>Orders<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/enterorder'.$branchgetid) }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Orders</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/vieworders') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Orders</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-exchange-alt"></i>
                  <p>Bank Transfers<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/entertransferbt'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Transfer</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewtransfersbt') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View  Transfers</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item" >
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clock"></i>
                  <p>Reminders<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addremindermodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Reminder</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewreminders') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Reminders</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-clipboard-check"></i>
                  <p>Reports<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/dailyreport') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Daily Report</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/partybalances') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Party Balances</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/chartofaccounts') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Charts of Accounts</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#choosesalesreportmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Sales Report</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  data-toggle="modal" data-target="#choosepurchasereportmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Purchase Report</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/fixingreport') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Fixing Report</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/vatreport') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>VAT Report</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/stockaging') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Stock Aging</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/soldoutreportbyvendor') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Sold Out</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/makingpnlbybarcode') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Making PnL</p>
                    </a>
                  </li>
                </ul>
                @if ($role == 1 && (int) $rowuser->branch == 0)
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/assetsandliabilities') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Assets & Liabilities</p>
                    </a>
                  </li>
                </ul>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/balancesheet1') }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Balance Sheet </p>
                    </a>
                  </li>
                </ul>
                @endif
              </li>
          @endif

          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas fa-people-arrows"></i>
              <p>Parties<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a  data-toggle="modal" data-target="#addpartymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Add Party </p>
                </a>
              </li>
              <li class="nav-item">
                <a  href="{{ url('/viewparties') }}"class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>View Parties</p>
                </a>
              </li>
            </ul>
          </li>

          @if ($role == 1)
              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-receipt"></i>
                  <p>Cheques<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/enterexpense'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Cheque</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a  href="{{ url('/viewexpenses') }}"class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Cheques</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-book"></i>
                  <p>Journals<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a  href="{{ url('/enterjournal'.$branchgetid) }}"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Enter Journal</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a  href="{{ url('/viewjournals') }}"class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Journals</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-folder-open"></i>
                  <p>Openings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/partyopenings') }}" class="nav-link">
                      <i class="fas fa-people-arrows nav-icon"></i>
                      <p>Party Openings</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-toolbox"></i>
                      <p>Metal Openings<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a href="{{ url('/openmetal'.$branchgetid) }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Open Metal</p>
                        </a>
                      </li>
                      <li class="nav-item">
                        <a href="{{ url('/viewopeningsm') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Openings</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-university"></i>
                  <p>Accounts<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/chartofaccounts') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Chart of Accounts</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addaccountmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add Account</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewaccounts') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Accounts</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-users"></i>
                  <p>Users<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a data-toggle="modal" data-target="#addusermodal"  data-backdrop="static" data-keyboard="false"  class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Add User </p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/viewusers') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>View Users</p>
                    </a>
                  </li>
                </ul>
              </li>

              <li class="nav-item">
                <a  class="nav-link">
                  <i class="nav-icon fas fa-cogs"></i>
                  <p>Settings<i class="right fas fa-angle-left"></i></p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="{{ url('/generalset') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>General </p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="{{ url('/generalbac') }}" class="nav-link">
                      <i class="far fa-circle nav-icon"></i>
                      <p>Backup</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-store"></i>
                      <p>Branches<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a data-toggle="modal" data-target="#addbranchmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Add Branch</p>
                        </a>
                      </li>
                      <li class="nav-item">
                        <a href="{{ url('/viewbranches') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Branches</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                  <li class="nav-item">
                    <a  class="nav-link">
                      <i class="nav-icon fas fa-money-check-alt"></i>
                      <p>Currencies<i class="right fas fa-angle-left"></i></p>
                    </a>
                    <ul class="nav nav-treeview">
                      <li class="nav-item">
                        <a  data-toggle="modal" data-target="#addcurrencymodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>Add Currency </p>
                        </a>
                      </li>
                      <li class="nav-item">
                        <a href="{{ url('/viewcurrencies') }}" class="nav-link">
                          <i class="far fa-circle nav-icon"></i>
                          <p>View Currencies</p>
                        </a>
                      </li>
                    </ul>
                  </li>
                </ul>
              </li>
          @endif
        @endif

        @if ($role == 1 || $role == 3)
          <li class="nav-item">
            <a  class="nav-link">
              <i class="nav-icon fas  fa-store"></i>
              <p>Shopify<i class="right fas fa-angle-left"></i></p>
            </a>
            <ul class="nav nav-treeview">
              <li class="nav-item">
                <a href="{{ url('/shopifytobeadded') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>To Be Added</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/shopifyactive') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Active</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/shopifyinvalid') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Invalid</p>
                </a>
              </li>
              @if ($role == 1)
              <li class="nav-item">
                <a  data-toggle="modal" data-target="#shopifypricechangemodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Price Change</p>
                </a>
              </li>
              <li class="nav-item">
                <a  data-toggle="modal" data-target="#shopifypricecheckmodal" data-backdrop="static" data-keyboard="false"  class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Price Check</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/shopifysyncinventory') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Sync Inventory</p>
                </a>
              </li>
              <li class="nav-item">
                <a href="{{ url('/viewfields') }}" class="nav-link">
                  <i class="far fa-circle nav-icon"></i>
                  <p>Fields</p>
                </a>
              </li>
              @endif
            </ul>
          </li>
        @endif

        </ul>
      </nav>
      <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
  </aside>

  <!-- Control Sidebar -->
  <aside class="control-sidebar control-sidebar-dark">
  </aside>
  <!-- /.control-sidebar -->

  <div id="loader"></div>

  {{-- Global modals (includes/header.php required all of these on every page) --}}
  @include('partials.global-modals')
  @stack('modals')

  @yield('content')

  {{-- includes/footer.php was an empty (commented out) footer --}}

</div>
<!-- ./wrapper -->

@include('partials.swal')

<script>
$(document).ready(function(){

  var exchange_rate_accuracy = {{ (int) $exchange_rate_accuracy }};

  const autonumericexchangeratemetal_rate = {
       modifyValueOnWheel: false,
      unformatOnSubmit : true,
      minimumValue: 0,
      decimalPlaces : exchange_rate_accuracy,
     };

  AutoNumeric.multiple(".autonumericexchangeratemetal_rate",null, autonumericexchangeratemetal_rate);

  $(window).keydown(function(event){
    if(event.keyCode == 13) {
      event.preventDefault();
      return false;
    }
  });

  function update_user_info()
  {
    var theuser='{{ $rowuser->userid }}';
    var tip = '{{ request()->ip() }}';
    $.ajax({
      url:"{{ url('/ajax/ajaxupdateuserinfo') }}",
      method:"POST",
      data:{
          quser:theuser, pip:tip
      }
    });
  }

  function get_online_users()
  {
   $.ajax({
    url:"{{ url('/ajax/ajaxgetonlineusers') }}",
    method:"POST",
    success:function(data)
    {
      $('.onlineusersdiv').html(data);
    }
   });
  }

  get_online_users();
  update_user_info();

  setInterval(function(){
    get_online_users();
    update_user_info();
  }, 6000);

  $(".main-sidebar,.navbar,.table-dark,.span1,.user-header,.modal-header").css("background-color","{{ $rowuser->color }}");

  $("#color-picker").change(function(){
          $(".main-sidebar,.navbar,.table-dark,.span1,.user-header,.modal-header").css("background-color",$("#color-picker").val());
          var color= $("#color-picker").val();
          var userid = '{{ $rowuser->userid }}';
          $.ajax({
           url:"{{ url('/ajax/ajaxthemecolor') }}",
           method:"POST",
           data:{
               colorr:color, useridd:userid
           }
          });
      });

  $('.usernotes').on('change keyup', function() {
            var id = '{{ $rowuser->userid }}';
            var val = $(this).val();
          $.ajax({
          url:"{{ url('/ajax/ajaxusernotes') }}",
          method:"POST",
          data:{
              qval:val, qid:id
          }
        });
      });

      $('#metal_rate').on('change keyup', function() {

        if(AutoNumeric.getAutoNumericElement('#metalozrate')){
          AutoNumeric.getAutoNumericElement('#metalozrate').set(($(this).val().replace(/,/g,'') / 0.92 * 31.1035) / 3.674);
        }

        if(AutoNumeric.getAutoNumericElement('#metal_ratesuggestprice2')){
          AutoNumeric.getAutoNumericElement('#metal_ratesuggestprice2').set($(this).val().replace(/,/g,''));
        }

          var val = $(this).val().replace(/,/g,'');

        $.ajax({
        url:"{{ url('/ajax/ajaxupdatemetalrate') }}",
        method:"POST",
        data:{
            qval:val
        }
      });
    });

    $('#actual_metal_rate').on('change keyup', function() {
        var val = $(this).val().replace(/,/g,'');
            $.ajax({
            url:"{{ url('/ajax/ajaxupdateactualmetalrate') }}",
            method:"POST",
            data:{
                qval:val
            }
            });
    });

    $('form').submit(function(e) {
        $('#loader').show();
    });

    var role  = {{ $role }};

    if(role == 2){
    $("#date,#datereceivepayment").attr('readonly','readonly');
    $("#date,#datereceivepayment").attr("style", "pointer-events: none;")
    $("#date,#datereceivepayment").attr("tabindex", -1)
    }

});

$(document).on('click', '[class*="btndelete"]:has(i.far.fa-window-close)', function() {

var modalBody = $('#deleteconfirmationmodal .modal-body');
var tr = '<table class="table table-bordered"><tbody>'+$(this).parent().parent().html()+'</tbody></table>';

// Convert the string to a jQuery object for manipulation
  var $html = $(tr);

  // Find all <td> elements that contain a <button> and remove those <td> elements
  $html.find('td:has(button)').remove();
  $html.find('td:has(a)').remove();

  // Convert the manipulated jQuery object back to a string
  var updatedHTML = $html.prop('outerHTML');

modalBody.html(updatedHTML);

$('#deleteconfirmationmodal').modal({
              backdrop: 'static',
              keyboard: false
          });
});
</script>

@stack('scripts')

</body>
</html>
