

<!-- Выдвижная боковая панель -->
<div class="left-bar">
 <nav class="menu">
  <!-- Пункт 1 -->
 

  <!-- Пункт 2 -->
 <div class="menu-item">
    <input type="radio" id="blog" name="accordion" class="menu-radio">
    <label for="blog" class="menu-link">Блог</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('blog.index') }}" class="{{ ($rout ?? '') === 'designed' ? 'active' : '' }}">
            Список
      </a>
      
    </div>
  </div>
 <div class="menu-item">
    <input type="radio" id="adverts" name="accordion" class="menu-radio">
    <label for="adverts" class="menu-link">Объявления</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('adverts.index') }}" class="{{ request()->routeIs('adverts.*') ? 'active' : '' }}">
            Объявления ааааааааааааа
      </a>
      <a href="{{ route('categories.index') }}" class="{{ request()->routeIs('categories.*') ? 'active' : '' }}">
            Категории
      </a>
      <a href="{{ route('attributes.index') }}" class="{{ request()->routeIs('attributes.*') ? 'active' : '' }}">
            Атрибуты
      </a>
      
    </div>
  </div>
 <div class="menu-item">
    <input type="radio" id="chat" name="accordion" class="menu-radio">
    <label for="chat" class="menu-link">чаты</label>
    <div 
	  class='submenu'
	  >
      <a href="{{ route('chat') }}" class="{{ ($rout ?? '') === 'designed' ? 'active' : '' }}">
            чаты
      </a>
      
    </div>
  </div>
 
</nav>
</div>





