@extends('admin::layouts.master')

@section('title', $title)

@section('content')
<div class="content-update">
    <div class="content-center">
        <form action="{{ route('admin.profile.update') }}" method="post"
            class="need_validate_form" novalidate>
            @csrf
            @method('PUT')

            <div class="admin-form">
                @include('admin::components.input', [
                    'title' => 'email',
                    'label' => __('auth::form.user.email'),
                    'value' => old('email', $user->email),
                ])

                @include('admin::components.input', [
                    'title' => 'first_name',
                    'label' => __('auth::form.user.first_name'),
                    'value' => old('first_name', $user->first_name),
                ])

                @include('admin::components.input', [
                    'title' => 'last_name',
                    'label' => __('auth::form.user.last_name'),
                    'value' => old('last_name', $user->last_name),
                ])

                @include('admin::components.input', [
                    'title' => 'phone',
                    'label' => __('auth::form.user.phone'),
                    'value' => old('phone', $user->phone),
                    'maxlength' => 18,
                    'placeholder' => '+7 (___) ___-__-__',
                    'class' => 'phone',
                ])

                @include('admin::components.input', [
                    'title' => 'password',
                    'label' => __('auth::form.user.password'),
                    'value' => '',
                    'clear' => '',
                ])

                @include('admin::components.input', [
                    'title' => 'password_confirmation',
                    'label' => __('auth::form.user.password_confirmation'),
                    'value' => '',
                    'clear' => '',
                ])
            </div>

            <button type="submit" class="btn btn-primary pull-left" style="margin-bottom:20px">
                @lang('admin::buttons.save')
            </button>
        </form>
    </div>
</div>
@endsection
