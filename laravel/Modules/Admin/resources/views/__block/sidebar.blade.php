

<!-- Выдвижная боковая панель -->
<div class="left-bar">
 <nav class="menu">
  <!-- Пункт 1 -->
 

  <!-- Пункт 2 -->
 <div class="menu-item">
    <input type="radio" id="blog" name="accordion" class="menu-radio">
    <label for="blog" class="menu-link">@lang('admin::sidebar.blog')</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('blog.index') }}" class="{{ ($rout ?? '') === 'designed' ? 'active' : '' }}">
            @lang('admin::sidebar.blog_list')
      </a>
      
    </div>
  </div>
 <div class="menu-item">
    <input type="radio" id="adverts" name="accordion" class="menu-radio">
    <label for="adverts" class="menu-link">@lang('admin::sidebar.adverts')</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('adverts.index') }}" class="{{ request()->routeIs('adverts.*') ? 'active' : '' }}">
            @lang('admin::sidebar.adverts')
      </a>
      <a href="{{ route('categories.index') }}" class="{{ request()->routeIs('categories.*') ? 'active' : '' }}">
            @lang('admin::sidebar.categories')
      </a>
      <a href="{{ route('attributes.index') }}" class="{{ request()->routeIs('attributes.*') ? 'active' : '' }}">
            @lang('admin::sidebar.attributes')
      </a>
      
    </div>
  </div>
 <div class="menu-item">
    <input type="radio" id="chat" name="accordion" class="menu-radio">
    <label for="chat" class="menu-link">@lang('admin::sidebar.chats')</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('chat') }}" class="{{ ($rout ?? '') === 'designed' ? 'active' : '' }}">
            @lang('admin::sidebar.chats')
      </a>
      
    </div>
  </div>
 
</nav>
</div>





