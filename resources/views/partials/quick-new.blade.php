{{--
  The Classic navbar's "+ New" menu (QuickBooks style), grouped like App\Support\QuickActions;
  the panel topbar shows the same list (resources/views/filament/quick-new.blade.php). Only the
  actions the role may use; an empty group is dropped, and the button too when nothing is left.
  Bootstrap's dropdown closes on Esc; on a phone the menu is a full-width sheet (css/ej-home.css).
--}}
<?php $quickMenu = \App\Support\QuickActions::menu(\App\Support\QuickActions::CLASSIC); ?>
@if ($quickMenu)
  <ul class="navbar-nav ej-quicknew">
    <li class="nav-item dropdown">
      <a class="btn btn-sm ej-quicknew-btn" data-toggle="dropdown" href="#" role="button" aria-haspopup="true" aria-expanded="false" title="Create something new" id="ejquicknew">
        <i class="fas fa-plus"></i> New
      </a>
      <div class="dropdown-menu ej-home ej-quicknew-menu" aria-labelledby="ejquicknew">
        <div class="ej-quicknew-grid">
          @foreach ($quickMenu as $group => $items)
            <div role="group" aria-label="{{ $group }}">
              <div class="ej-quicknew-head">{{ $group }}</div>
              @foreach ($items as $item)
                @if ($item['modal'])
                  <a class="dropdown-item" href="#" role="button" data-toggle="modal" data-target="#{{ $item['modal'] }}" data-backdrop="static" data-keyboard="false"><i class="{{ $item['icon'] }} fa-fw"></i>{{ $item['label'] }}</a>
                @else
                  <a class="dropdown-item" href="{{ $item['url'] }}"><i class="{{ $item['icon'] }} fa-fw"></i>{{ $item['label'] }}</a>
                @endif
              @endforeach
            </div>
          @endforeach
        </div>
      </div>
    </li>
  </ul>
@endif
