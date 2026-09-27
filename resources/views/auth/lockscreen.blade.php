{{-- Port of lockscr.php --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title> Portal | {{ $company_name }} </title>
  @include('partials.cdns')
</head>
<body class="hold-transition lockscreen">
@include('partials.preloader')

<!-- Automatic element centering -->
<div class="lockscreen-wrapper">
  <div class="lockscreen-logo" >
  <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}"  width="65%" />
  </div>
  <!-- User name -->
  <div class="lockscreen-name">{{ $lockuser->username }}</div>

  <!-- START LOCK SCREEN ITEM -->
  <div class="lockscreen-item">
    <!-- lockscreen image -->
    <div class="lockscreen-image">
      <img src="{{ fetchdp($lockuser->userid) }}"  >
    </div>
    <!-- /.lockscreen-image -->

    <!-- lockscreen credentials (contains the form) -->
    <form class="lockscreen-credentials" method="post" action="{{ url('/lockscr') }}">
      @csrf
      <div class="input-group">
        <input type="password" class="form-control" placeholder="Password" name="member_password">

        <div class="input-group-append">
          <button type="submit" class="btn" name="login" value="login">
            <i class="fas fa-arrow-right text-muted"></i>
          </button>
        </div>
      </div>
    </form>
    <!-- /.lockscreen credentials -->

  </div>
  <!-- /.lockscreen-item -->
  <div class="help-block text-center">
    Enter your password to retrieve your session
  </div>
  <div class="text-center">
    <a href="{{ url('/?diff=1') }}">Or sign in as a different user</a>
  </div>
  <div class="lockscreen-footer text-center">
  <strong>Copyright &copy; <a href="{{ $website }}" >{{ $company_name }} </a>.</strong><br> All rights reserved.
  </div>
</div>
<!-- /.center -->
@include('partials.swal')
</body>
</html>
