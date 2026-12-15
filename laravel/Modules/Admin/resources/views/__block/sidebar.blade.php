<!-- Выдвижная боковая панель -->
<div class="left-bar">
 <nav class="menu">

@can('view_blog')
 <div class="menu-item">
    <input type="radio" id="blog" name="accordion" class="menu-radio" {{ request()->routeIs('blog.*') ? 'checked' : '' }}>
    <label for="blog" class="menu-link">@lang('admin::sidebar.blog')</label>
    <div class="submenu">
      <a href="{{ route('blog.index') }}" class="{{ request()->routeIs('blog.*') ? 'active' : '' }}">
            @lang('admin::sidebar.blog_list')
      </a>
    </div>
  </div>
@endcan

@canany(['view_advert', 'view_category', 'view_attribute'])
 <div class="menu-item">
    <input type="radio" id="adverts" name="accordion" class="menu-radio" {{ request()->routeIs('adverts.*', 'categories.*', 'attributes.*') ? 'checked' : '' }}>
    <label for="adverts" class="menu-link">@lang('admin::sidebar.adverts')</label>
    <div class="submenu">
      @can('view_advert')
      <a href="{{ route('adverts.index') }}" class="{{ request()->routeIs('adverts.*') ? 'active' : '' }}">
            @lang('admin::sidebar.adverts')
      </a>
      @endcan
      @can('view_category')
      <a href="{{ route('categories.index') }}" class="{{ request()->routeIs('categories.*') ? 'active' : '' }}">
            @lang('admin::sidebar.categories')
      </a>
      @endcan
      @can('view_attribute')
      <a href="{{ route('attributes.index') }}" class="{{ request()->routeIs('attributes.*') ? 'active' : '' }}">
            @lang('admin::sidebar.attributes')
      </a>
      @endcan
    </div>
  </div>
@endcanany

@can('view_chat')
 <div class="menu-item">
    <input type="radio" id="chat" name="accordion" class="menu-radio" {{ request()->routeIs('chat*') ? 'checked' : '' }}>
    <label for="chat" class="menu-link">@lang('admin::sidebar.chats')</label>
    <div class="submenu">
      <a href="{{ route('chat') }}" class="{{ request()->routeIs('chat*') ? 'active' : '' }}">
            @lang('admin::sidebar.chats')
      </a>
    </div>
  </div>
@endcan

@canany(['view_user', 'view_role', 'view_permission'])
 <div class="menu-item">
      <input type="radio" id="menu-2" name="accordion" class="menu-radio" {{ request()->routeIs('user.*', 'role.*', 'permission.*') ? 'checked' : '' }}>
      <label for="menu-2" class="menu-link">Пользователи</label>
      <div class="submenu">
        @can('view_user')
        <a
          href="{{ route('user.index') }}"
          class="{{ request()->routeIs('user.*') ? 'active' : '' }}">
          Список юзеров</a>
        @endcan

        @can('view_role')
        <a
          href="{{ route('role.index') }}"
          class="{{ request()->routeIs('role.*') ? 'active' : '' }}">
          Список ролей</a>
        @endcan

        @can('view_permission')
        <a
          href="{{ route('permission.index') }}"
          class="{{ request()->routeIs('permission.*') ? 'active' : '' }}">
          Список прав</a>
        @endcan
      </div>
    </div>
@endcanany

@can('view_profile')
 <div class="menu-item">
    <input type="radio" id="profile" name="accordion" class="menu-radio" {{ request()->routeIs('admin.profile.*') ? 'checked' : '' }}>
    <label for="profile" class="menu-link">Профиль</label>
    <div class="submenu">
      <a href="{{ route('admin.profile.avatar') }}" class="{{ request()->routeIs('admin.profile.avatar') ? 'active' : '' }}">
            Аватар
      </a>
      <a href="{{ route('admin.profile.edit') }}" class="{{ request()->routeIs('admin.profile.edit') ? 'active' : '' }}">
            Данные профиля
      </a>
    </div>
  </div>
@endcan

 </nav>
</div>
