<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Controllers;

use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\DeleteAction;

use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\UpdateAction as ModelUpdateAction;

use Modules\Adverts\Validations\NedvijimostValidation;

class NedvijimostController extends AdvertsController
{
    protected $action_create = ModelUpdateAction::class;

    protected $action_update = ModelUpdateAction::class;

    protected $action_delete = DeleteAction::class;

    protected $validator_class = NedvijimostValidation::class;
}
