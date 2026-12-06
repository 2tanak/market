<!DOCTYPE html>
  @include('adverts::__block.head')



<body>
   <div class='main'>
      @include('adverts::__block.main_navbar')

      <div class='main-content container'>
         
          
			
        <div class="content">
		   @include('adverts::__block.page_header')
		   @include('adverts::__block.notifications')
           @yield('content')
		</div>

      </div>


      @include('adverts::__block.footer')

      
      
   </div>
</body>

</html>