@php
    $types = [
        'text' => 'Текст (text)',
        'number' => 'Число (number)',
        'integer' => 'Целое число (integer)',
        'select' => 'Выпадающий список (select)',
        'checkbox' => 'Флажок (checkbox)',
    ];
    $selectedType = old('type', $model->type ?: 'text');

    $rawOptions = old('options', is_array($model->options) ? implode("\n", $model->options) : '');
    if (is_array($rawOptions)) {
        $rawOptions = implode("\n", $rawOptions);
    }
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
        <select
            name="type"
            id="type"
            class="form-select"
            onchange="document.getElementById('attribute-options-group').style.display = this.value === 'select' ? 'flex' : 'none';">
            @foreach ($types as $typeKey => $typeLabel)
                <option value="{{ $typeKey }}" {{ (string) $selectedType === (string) $typeKey ? 'selected' : '' }}>
                    {{ $typeLabel }}
                </option>
            @endforeach
        </select>
    </div>
    <br>

    <div
        id="attribute-options-group"
        class="form-group"
        style="{{ $selectedType === 'select' ? '' : 'display: none;' }}">
        <label for="options">Варианты для списка (по одному на строку или через запятую)</label>
        @if ($errors->has('options'))
            <span class="help-block">
                <strong>{{ $errors->first('options') }}</strong>
            </span>
        @endif
        <textarea
            class="form-control form-textarea"
            id="options"
            name="options"
            placeholder="Например:&#10;64 ГБ&#10;128 ГБ&#10;256 ГБ">{{ $rawOptions }}</textarea>
    </div>
</div>
