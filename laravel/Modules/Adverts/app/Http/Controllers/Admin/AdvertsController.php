<?php

namespace Modules\Adverts\Http\Controllers\Admin;

use Illuminate\Routing\Controller;
use Modules\Admin\Traits\MainCrudMethod;
use Modules\Adverts\Model\Listing\Model;
use Modules\Adverts\Validations\AdvertsValidation;
use Modules\Entity\Actions\Base\DeleteAction as ModelDeleteAction;
use Modules\Entity\Actions\Base\UpdateAction as ModelCreateAction;
use Modules\Entity\Actions\Base\UpdateAction as ModelUpdateAction;

class AdvertsController extends Controller
{
    use MainCrudMethod;

    protected $informers = true;

    protected $view_path = 'adverts::admin.adverts';

    protected $route_path = 'adverts';

    protected $title_path = 'adverts::breadcrumbs.adverts';

    protected $def_model = Model::class;

    protected $action_create = ModelCreateAction::class;

    protected $action_update = ModelUpdateAction::class;

    protected $action_delete = ModelDeleteAction::class;

    protected $validator_class = AdvertsValidation::class;
}
