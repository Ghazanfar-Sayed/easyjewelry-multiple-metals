{{-- Port of index.php (login page) --}}
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta http-equiv="X-UA-Compatible" content="IE=edge">
  <title> Portal | {{ $company_name }} </title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  @include('partials.cdns')
</head>

<body class="hold-transition login-page">
@include('partials.preloader')
<div class="login-box">
  <div class="login-logo">
    <img src="{{ asset('assets/logo/'.$widelogopicid.'.png') }}" width="85%"/>
  </div>
  <!-- /.login-logo -->
  <div class="card">
    <div class="card-body login-card-body">
      <p class="login-box-msg"><b>Log in to start your session</b></p>

      <form action="{{ url('/login') }}" method="post">
        @csrf
        <div class="input-group mb-3">
          <input type="email" class="form-control" placeholder="Email" name="member_email" value="{{ old('member_email', $member_login ?? '') }}" required>
          <div class="input-group-append">
            <div class="input-group-text">
              <span class="fas fa-envelope"></span>
            </div>
          </div>
        </div>
        <div class="input-group mb-3">
          <input type="password" class="form-control" placeholder="Password" name="member_password" required>
          <div class="input-group-append">
            <div class="input-group-text">
              <span class="fas fa-lock"></span>
            </div>
          </div>
        </div>
        <div class="row">
          <div class="col-8">
            <div class="icheck-primary">
              <input type="checkbox" name="remember" id="remember" value="1" checked/>
              <label for="remember">
                Remember Me
              </label>
            </div>
          </div>
          <!-- /.col -->
          <div class="col-4">
            <button type="submit" class="btn btn-primary btn-block" name="login" value="Login">Log In</button>
          </div>
          <!-- /.col -->
        </div>
      </form>

    </div>
    <!-- /.login-card-body -->
  </div>

</div>
<br>
<!-- /.login-box -->
<div allign="right">
  <footer>
   <strong>Copyright &copy; <a href="{{ $website }}" >{{ $company_name }} </a>.</strong> All rights reserved.
  </footer>
</div>
@include('partials.swal')
</body>
</html>
