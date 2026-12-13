
<div class="content-right">

     <details class="lang-dropdown" open>
         <summary class="lang-title">@lang('admin::language.title')</summary>
         <ul class="lang-list">
             @foreach ($sys_lang->getAr() as $k => $v)
             <li class="lang-item">
                 <a href="{{ route($route_path.'.edit', $model) }}?lang={{ $k }}"
                     @class([ 'lang-link' , 'active'=> ($lang === $k) || (blank($lang) && env('APP_LOCALE') === $k)
                     ])>
                     {{ \Illuminate\Support\Facades\Lang::has('admin::language.names.' . $k) ? __('admin::language.names.' . $k) : $v }}
                 </a>

             </li>
             @endforeach
         </ul>
     </details>
 </div>