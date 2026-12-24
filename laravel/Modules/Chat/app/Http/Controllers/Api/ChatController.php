<?php

namespace Modules\Chat\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as Users;

class ChatController extends Controller
{
    public function chat(Request $request, ?Users $user_partner = null)
    {
        if ($user_partner && $request->filled('listing_id')) {
            $listingId = $request->integer('listing_id');
            $user_partner->listing_id = $listingId;
            //$user_partner->listing_title = Listing::find($listingId)?->title;
        }

        return response()->json($user_partner);
    }
}
