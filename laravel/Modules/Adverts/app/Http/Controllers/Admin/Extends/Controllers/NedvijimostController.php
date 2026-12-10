<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Controllers;

use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\AdvertDeleteAction as ModelDeleteAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\AdvertUpdateAction as ModelCreateAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\AdvertUpdateAction as ModelUpdateAction;
use Modules\Adverts\Validations\NedvijimostValidation;

class NedvijimostController extends AdvertsController
{
    protected $action_create = ModelCreateAction::class;

    protected $action_update = ModelUpdateAction::class;

    protected $action_delete = ModelDeleteAction::class;

    protected $validator_class = NedvijimostValidation::class;
}
