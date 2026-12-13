	<input type="checkbox" id="burger-toggle" class="burger-checkbox">

<!-- Шапка сайта -->

<header class="main-header">

<div class="header container">
  <!-- Иконка бургера (связана с чекбоксом через id)
  
  <label for="burger-toggle" class="burger-btn">
    <span></span>
  </label>
  -->
  
  
  
  
  <div class="header-actions">
    <div class="lang-menu" id="langMenu">
      <button type="button" class="lang-btn" id="langBtn">
        <span>{{ strtoupper(app()->getLocale()) }}</span>
        <svg width="12" height="12" viewBox="0 0 24 24"><path fill="currentColor" d="M7 10l5 5 5-5z"/></svg>
      </button>

      <div class="dropdown-menu" id="langDropdownMenu">
        @foreach (\Modules\Entity\Model\SysLang\SysLang::getAr() as $k => $v)
          <a href="{{ request()->fullUrlWithQuery(['lang' => $k]) }}"
             @class(['dropdown-item', 'active' => app()->getLocale() === $k])>
            {{ \Illuminate\Support\Facades\Lang::has('admin::language.names.' . $k) ? __('admin::language.names.' . $k) : $v }}
          </a>
        @endforeach
      </div>
    </div>

    <div class="profile-menu" id="profileMenu">
      <button type="button" class="profile-btn" id="profileBtn">
        <span>@lang('admin::navbar.profile')</span>
        <svg width="12" height="12" viewBox="0 0 24 24"><path fill="currentColor" d="M7 10l5 5 5-5z"/></svg>
      </button>

      <!-- Всплывающее окно -->
      <div class="dropdown-menu" id="dropdownMenu">
    @auth
        <a href="/admin" class="dropdown-item">@lang('admin::navbar.overview')</a>
        <hr class="dropdown-divider">
        <a href="{{ route('admin_logout') }}" class="dropdown-item logout-btn">@lang('admin::navbar.logout')</a>
    @else
        <a href="{{ route('login') }}" class="dropdown-item">@lang('admin::navbar.login')</a>
    @endauth
</div>
    </div>
  </div>
  
  </div>
  
</header>