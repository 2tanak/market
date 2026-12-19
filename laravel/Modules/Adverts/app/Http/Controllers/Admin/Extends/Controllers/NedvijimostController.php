<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\AdvertDeleteAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\DeleteAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\UpdateAction as ModelUpdateAction;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;
use Modules\Adverts\Validations\NedvijimostValidation;

class NedvijimostController extends AdvertsController
{
    protected $action_create = ModelUpdateAction::class;

    protected $action_update = ModelUpdateAction::class;

    protected $action_delete = DeleteAction::class;

    protected $validator_class = NedvijimostValidation::class;

    public function destroyRoom(ListingRoom $room, Request $request): JsonResponse
    {
        abort_if(! $room->listing()->whereNotNull('parent_id')->exists(), 404);

        (new AdvertDeleteAction($room, $request))->run();

        return response()->json([
            'status' => 'deleted',
            'id' => $room->id,
        ]);
    }
}
