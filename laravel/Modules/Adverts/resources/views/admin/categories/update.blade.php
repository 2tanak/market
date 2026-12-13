@extends('adverts::layouts.master')

@section('content')
<div class="content-update">
    <div class="content-center">
        @if($model?->id)
            <form action="{{ route($route_path . '.update', $model) }}" method="post" enctype="multipart/form-data"
                class="need_validate_form" novalidate>
                @method('PUT')
        @else
            <form action="{{ route($route_path . '.store') }}" method="post" enctype="multipart/form-data"
                class="need_validate_form" novalidate>
        @endif

            @include('adverts::admin.categories.__form')

            <input type="hidden" name="_token" value="{{ csrf_token() }}">
            <input type="hidden" name="lang" value="{{ app()->getLocale() }}">

            <button type="submit" class="btn btn-primary pull-left" style="margin-bottom:20px">
                @isset($model->id)
                    @lang('admin::buttons.update')
                @else
                    @lang('admin::buttons.save')
                @endisset
            </button>

        </form>
    </div>
</div>
@endsection

@section('js_block')
@parent
<script src="{{ asset('lib/tom-select/tom-select.complete.min.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const attributesSelect = document.getElementById('attributes');
        if (attributesSelect && window.TomSelect) {
            new TomSelect(attributesSelect, {
                plugins: ['remove_button'],
                create: false,
            });
        }
    });
</script>
@endsection
