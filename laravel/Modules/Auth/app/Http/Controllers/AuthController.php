<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Modules\Auth\Http\Requests\AuthRequest;
use Modules\Auth\Model\Users\Model as User;
use Modules\Auth\Services\TokenService;
use Modules\Auth\Validations\RegistrationValidation;

class AuthController extends Controller
{
    public function index()
    {
        return view('auth::login');
    }

    public function showRegistrationForm()
    {
        return view('auth::registration');
    }

    public function registration(Request $request, TokenService $tokenService)
    {
        $validation = new RegistrationValidation;
        $validator = Validator::make(
            $request->all(),
            $validation->rules($request->all()),
            $validation->messages()
        );

        if ($validator->fails()) {
            return redirect()
                ->back()
                ->withErrors($validator)
                ->withInput($request->except('password', 'password_confirmation'));
        }

        $data = $validator->validated();
        $data['blocked'] = 0;

        $user = User::create($data);
        $user->assignRole('user');

        Auth::login($user);
        $request->session()->regenerate();

        $token = $tokenService->verify_token($user);
        session(['api_token' => $token]);

        return redirect()->route('admin_index')->with('success', 'Регистрация прошла успешно');
    }

    public function check_login(AuthRequest $request, TokenService $tokenService)
    {
        try {
            if (Auth::attempt(['email' => $request->email, 'password' => $request->password])) {
                $request->session()->regenerate();
                $user = $request->user();

                $token = $tokenService->verify_token($user);
                session(['api_token' => $token]);

                if ($request->ajax()) {
                    return response()->json([
                        'success' => true,
                        'user' => $user,
                        'token' => $token,
                    ], 201);
                }

                return redirect()->route('admin_index')->with('success', trans('auth::messages.success_login'));
            }

            return redirect()->route('login')->with('error', 'Неверные данные');
        } catch (Exception) {
            return redirect()->route('login')->with('error', trans('messages.auth.errorException'));
        }
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->forget('api_token');

        if ($request->lang) {
            return redirect('/'.$request->lang.'/');
        }

        return redirect('/');
    }
}
