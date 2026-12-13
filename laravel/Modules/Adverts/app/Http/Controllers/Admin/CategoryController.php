<?php

namespace Modules\Adverts\Http\Controllers\Admin;

use Illuminate\Routing\Controller;
use Modules\Admin\Traits\MainCrudMethod;
use Modules\Adverts\Actions\Category\DeleteAction as ModelDeleteAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\CategoryUpdateAction as ModelCreateAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\CategoryUpdateAction as ModelUpdateAction;
use Modules\Adverts\Model\Category\Model;
use Modules\Adverts\Validations\CategoryValidation;

class CategoryController extends Controller
{
    use MainCrudMethod;

    protected $informers = true;

    protected $view_path = 'adverts::admin.categories';

    protected $route_path = 'categories';

    protected $title_path = 'adverts::breadcrumbs.categories';

    protected $def_model = Model::class;

    protected $action_create = ModelCreateAction::class;

    protected $action_update = ModelUpdateAction::class;

    protected $action_delete = ModelDeleteAction::class;

    protected $validator_class = CategoryValidation::class;
}
