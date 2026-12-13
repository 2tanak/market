<?php

namespace Modules\Adverts\Http\Controllers\Admin;

use Illuminate\Routing\Controller;
use Modules\Admin\Traits\MainCrudMethod;
use Modules\Adverts\Actions\Attribute\DeleteAction as ModelDeleteAction;
use Modules\Adverts\Actions\Attribute\UpdateAction as ModelCreateAction;
use Modules\Adverts\Actions\Attribute\UpdateAction as ModelUpdateAction;
use Modules\Adverts\Model\Attribute\Model;
use Modules\Adverts\Validations\AttributeValidation;

class AttributeController extends Controller
{
    use MainCrudMethod;

    protected $informers = true;

    protected $view_path = 'adverts::admin.attributes';

    protected $route_path = 'attributes';

    protected $title_path = 'adverts::breadcrumbs.attributes';

    protected $def_model = Model::class;

    protected $action_create = ModelCreateAction::class;

    protected $action_update = ModelUpdateAction::class;

    protected $action_delete = ModelDeleteAction::class;

    protected $validator_class = AttributeValidation::class;
}
