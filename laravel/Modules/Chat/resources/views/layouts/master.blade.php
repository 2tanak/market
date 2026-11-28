<!DOCTYPE html>
@include('admin::__block.head')

<body>
  <div id="app">
  
  @if(Auth::check())
	          <socket 
               :is-ready="true">
            </socket>
        @endif
  
  
    <div class="main">
      @include('admin::__block.main_navbar')

      <div class="main-content container">
        @include('chat::__block.sidebar')

        <div class="content">
          @include('admin::__block.page_header')
          @include('admin::__block.notifications')
          @yield('content')
		   <chat></chat>
        </div>
      </div>

      @include('admin::__block.footer')
    </div>
  </div>
</body>
</html>
