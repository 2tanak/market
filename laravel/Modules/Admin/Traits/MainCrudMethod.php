<?php

namespace Modules\Admin\Traits;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

trait MainCrudMethod
{
    use AuthorizesRequests;
    use MainCreateMethod;
    use MainDeleteMethod;
    use MainListMethod;
    use MainShowMethod;
    use MainSystemMethods;
    use MainUpdateMethod;
    // use Utils;
}
