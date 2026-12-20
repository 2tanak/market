<?php

namespace Modules\Chat\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as Users;

class ChatController extends Controller
{
    public function chat(Request $request, ?Users $user_partner = null)
    {
        if ($user_partner && $request->filled('listing_id')) {
            $user_partner->listing_title = Listing::find($request->integer('listing_id'))?->title;
        }

        return view('chat::chat', [
            'user_partner' => $user_partner,
        ]);
    }

    public function chat_test(Request $request, ?Users $user = null)
    {
        // dd($user);
        return response()->json(['ok' => $user]);
    }
}
