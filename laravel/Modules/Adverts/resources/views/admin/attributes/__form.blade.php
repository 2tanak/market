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

    $slugs = $model::DEFAULT_SLUGS;
    $selectedSlug = old('slug', $model->slug);
    if (! empty($selectedSlug) && ! array_key_exists($selectedSlug, $slugs)) {
        $slugs[$selectedSlug] = $selectedSlug;
    }
@endphp

<div class="admin-form">
    @include('admin::components.input', [
        'title' => 'name',
        'value' => old('name', $model->name),
        'placeholder' => 'Название атрибута...',
        'maxlength' => 255,
    ])

    <div class="form-group">
        <label for="slug">Slug</label>
        @if ($errors->has('slug'))
            <span class="help-block">
                <strong>{{ $errors->first('slug') }}</strong>
            </span>
        @endif
        <select name="slug" id="slug" class="form-select">
            <option value="">-- Оставьте пустым для автогенерации --</option>
            @foreach ($slugs as $slugKey => $slugLabel)
                <option value="{{ $slugKey }}" {{ (string) $selectedSlug === (string) $slugKey ? 'selected' : '' }}>
                    {{ $slugLabel }}
                </option>
            @endforeach
        </select>
    </div>
    <br>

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

    <div class="form-group" id="options-wrapper" style="display: none; margin-top: 15px;">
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
