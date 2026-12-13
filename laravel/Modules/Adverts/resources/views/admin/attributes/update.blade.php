@extends('admin::layouts.master')
@section('title', $title)
@section('css_block')
@parent
<link rel="stylesheet" href="/lib/tom-select/bootstrap5.min.css">
<link rel="stylesheet" href="/lib/scropper/scropper.css">
@endsection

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

            @include('adverts::admin.attributes.__form')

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
<script>
document.addEventListener('DOMContentLoaded', () => {
    const typeSelect = document.querySelector('[name="type"]');
    const wrapper = document.getElementById('options-wrapper');
    const list = document.getElementById('options-list');
    const addBtn = document.getElementById('add-option');

    if (!typeSelect || !wrapper || !list || !addBtn) {
        return;
    }

    const createRow = (val = '') => {
        const div = document.createElement('div');
        div.className = 'option-row';
        div.style.cssText = 'display: flex; gap: 8px; margin-bottom: 8px;';

        const input = document.createElement('input');
        input.type = 'text';
        input.name = 'options[]';
        input.value = val;
        input.className = 'form-control';
        input.placeholder = @json(__('adverts::form.attributes.option_placeholder'));

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-danger remove-option';
        removeBtn.textContent = '✕';

        div.appendChild(input);
        div.appendChild(removeBtn);
        list.appendChild(div);
    };

    const toggle = () => {
		const optionTypes = ['select', 'checkbox'];
		
        const hasOptions = optionTypes.includes(typeSelect.value);
        wrapper.style.display = hasOptions ? 'block' : 'none';
        if (hasOptions && list.children.length === 0) {
           createRow();
        }
    };

    addBtn.addEventListener('click', () => createRow());

    list.addEventListener('click', (e) => {
        const removeBtn = e.target.closest('.remove-option');
        if (removeBtn) {
            removeBtn.closest('.option-row')?.remove();
        }
    });

    typeSelect.addEventListener('change', toggle);
    toggle();
});
</script>
@endsection
