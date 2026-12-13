

<!-- Выдвижная боковая панель -->
<div class="left-bar">
 <nav class="menu">
  <!-- Пункт 1 -->
 

@role('admin')
  <!-- Пункт 2 -->
 <div class="menu-item">
    <input type="radio" id="blog" name="accordion" class="menu-radio" {{ request()->routeIs('blog.*') ? 'checked' : '' }}>
    <label for="blog" class="menu-link">@lang('admin::sidebar.blog')</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('blog.index') }}" class="{{ request()->routeIs('blog.*') ? 'active' : '' }}">
            @lang('admin::sidebar.blog_list')
      </a>
      
    </div>
  </div>
@endrole
@hasanyrole('admin|user')
 <div class="menu-item">
    <input type="radio" id="adverts" name="accordion" class="menu-radio" {{ request()->routeIs('adverts.*', 'categories.*', 'attributes.*') ? 'checked' : '' }}>
    <label for="adverts" class="menu-link">@lang('admin::sidebar.adverts')</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('adverts.index') }}" class="{{ request()->routeIs('adverts.*') ? 'active' : '' }}">
            @lang('admin::sidebar.adverts')
      </a>
      @role('admin')
      <a href="{{ route('categories.index') }}" class="{{ request()->routeIs('categories.*') ? 'active' : '' }}">
            @lang('admin::sidebar.categories')
      </a>
      <a href="{{ route('attributes.index') }}" class="{{ request()->routeIs('attributes.*') ? 'active' : '' }}">
            @lang('admin::sidebar.attributes')
      </a>
      @endrole
      
    </div>
  </div>

 <div class="menu-item">
    <input type="radio" id="chat" name="accordion" class="menu-radio" {{ request()->routeIs('chat*') ? 'checked' : '' }}>
    <label for="chat" class="menu-link">@lang('admin::sidebar.chats')</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('chat') }}" class="{{ request()->routeIs('chat*') ? 'active' : '' }}">
            @lang('admin::sidebar.chats')
      </a>
      
    </div>
  </div>
@endhasanyrole

@role('admin')
 <div class="menu-item">
      <input type="radio" id="menu-2" name="accordion" class="menu-radio" {{ request()->routeIs('user.*', 'role.*', 'permission.*') ? 'checked' : '' }}>
      <label for="menu-2" class="menu-link">Пользователи</label>
      <div class="submenu">
        <a
          href="{{ route('user.index') }}"
          class="{{ request()->routeIs('user.*') ? 'active' : '' }}">
          Список юзеров</a>

        <a
          href="{{ route('role.index') }}"
          class="{{ request()->routeIs('role.*') ? 'active' : '' }}">
          Список ролей</a>

        <a
          href="{{ route('permission.index') }}"
          class="{{ request()->routeIs('permission.*') ? 'active' : '' }}">
          Список прав</a>
      </div>
    </div>
@endrole
</nav>
</div>





