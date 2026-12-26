<?php

namespace Modules\Auth\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Http\Requests\AuthRequest;
use Modules\Auth\Http\Resources\UserResource;
use Modules\Auth\Model\Users\Model as User;
use Modules\Auth\Services\TokenService;

class AuthController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(User $user)
    {
        try {
            return response()->json([
                'success' => true,
                'user' => $user,
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'error' => $e,
            ], 401);
        }
    }

    /**
     * Show the form for creating a new resource.
     */
    public function login(AuthRequest $request, TokenService $tokenService)
    {
        $credentials = $request->validated();

        try {
            $user = User::where('email', $credentials['email'])->first();

            if (! $user || ! Hash::check($credentials['password'], $user->password)) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }

            $token = $tokenService->verify_token($user);

            if ($request->hasSession()) {
                Auth::login($user);
                $request->session()->regenerate();
                session(['api_token' => $token]);
            }

            return response()->json([
                'user' => new UserResource($user),
                'token' => $token,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function logout(Request $request)
    {
        try {
            Auth::logout();

            return response()->json([
                'success' => true,
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'error' => $e,
            ], 422);
        }
    }

    public function register(AuthRequest $request) // RedirectResponse
    {
        try {
            $requestData = $request->all();
            User::create($requestData);

            return response()->json([
                'success' => true,
            ], 201);

        } catch (Exception $e) {
            return response()->json([
                'error' => $e,
            ], 422);
        }
    }
}
