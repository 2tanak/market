@php
    $options = old('options', is_array($model->options ?? null) ? $model->options : []);
    if (! is_array($options)) {
        $options = [];
    }

    $types = [
        'text' => 'Текст (text)',
        'number' => 'Число (number)',
        'integer' => 'Целое число (integer)',
        'select' => 'Выпадающий список (select)',
        'checkbox' => 'Флажок (checkbox)',
    ];
    $selectedType = old('type', $model->type ?: 'text');
@endphp

<div class="admin-form">
    @include('admin::components.input', [
        'title' => 'name',
        'value' => old('name', $model->name),
        'placeholder' => 'Название атрибута...',
        'maxlength' => 255,
    ])

    @include('admin::components.input', [
        'title' => 'slug',
        'value' => old('slug', $model->slug),
        'placeholder' => 'Оставьте пустым для автогенерации...',
        'maxlength' => 255,
    ])

    <div class="form-group">
        <label for="type">Тип поля</label>
        @if ($errors->has('type'))
            <span class="help-block">
                <strong>{{ $errors->first('type') }}</strong>
            </span>
        @endif
        <select name="type" id="type" class="form-select">
            @foreach ($types as $typeKey => $typeLabel)
                <option value="{{ $typeKey }}" {{ (string) $selectedType === (string) $typeKey ? 'selected' : '' }}>
                    {{ $typeLabel }}
                </option>
            @endforeach
        </select>
    </div>
    <br>

    <div class="form-group" id="options-wrapper" style="{{ $selectedType === 'select' ? 'display: block;' : 'display: none;' }} margin-top: 15px;">
        <label><b>Варианты списка</b></label>
        @if ($errors->has('options'))
            <span class="help-block">
                <strong>{{ $errors->first('options') }}</strong>
            </span>
        @endif
        <div id="options-list">
            @foreach ($options as $option)
                <div class="option-row" style="display: flex; gap: 8px; margin-bottom: 8px;">
                    <input type="text" name="options[]" value="{{ $option }}" class="form-control" placeholder="Значение...">
                    <button type="button" class="btn btn-danger remove-option">✕</button>
                </div>
            @endforeach
        </div>

        <button type="button" id="add-option" class="btn btn-secondary" style="margin-top: 5px;">+ Добавить вариант</button>
    </div>
</div>
