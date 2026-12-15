@extends('admin::layouts.master')

@section('title', $title)

@section('css_block')
    @parent
    <link rel="stylesheet" href="/lib/scropper/scropper.css">
@endsection

@section('content')
<div class="content-update">
    <div class="content-center">
        <form action="{{ route('admin.profile.avatar.update') }}" method="post" enctype="multipart/form-data"
            class="need_validate_form" novalidate>
            @csrf
            @method('PUT')

            <div class="admin-form">
                @include('admin::components.image', ['model' => $user])
            </div>

            <button type="submit" class="btn btn-primary pull-left" style="margin-bottom:20px">
                @lang('admin::buttons.save')
            </button>
        </form>
    </div>
</div>
@endsection

@section('js_block')
    <script src="/lib/scropper/scropper.js"></script>
    @vite(['Modules/Admin/resources/assets/js/avatar_scopper.js'])
    @parent
@endsection
