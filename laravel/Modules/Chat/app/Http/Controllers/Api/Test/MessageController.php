<?php

namespace Modules\Chat\Http\Controllers\Api\Test;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Validator;
use Modules\Chat\Events\Privates;
use Modules\Chat\Jobs\CheckMessageDelivery;
use Modules\Chat\Model\Chats\Model as Chat;
use Modules\Chat\Model\Messages\Model as Messages;
use Modules\Chat\Resources\MessageResource;
use Modules\Chat\Services\ChatTrace;

class MessageController extends Controller
{
    public function privatIndex(Request $request)
    {
        return view('chat::privat');
    }


    public function readStatus(Request $request)
    {
        // прочитано юзером после открытия чата

        $validator = Validator::make($request->all(), [
            'sender_id' => 'required|integer',
            'chat_id' => 'required|integer',
            'status' => 'required|integer|in:2,3',
            'message_ids' => 'required|array|min:1',
            'message_ids.*' => 'integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['error' => 'Invalid data'], 422);
        }
        $newStatus = (int) $request->status;
        $sender_id = $request->sender_id;
        $chat_id = $request->chat_id;
        $ids = $request->message_ids;
        $myId = auth()->id();
        $channels = $request->channels ?? 'action';
       

        return response()->json(['status' => $newStatus, 'ids' => $ids]);
    }
}
