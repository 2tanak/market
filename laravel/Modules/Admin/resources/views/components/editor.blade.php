  <!-- Поле Description -->
    <div class="form-group">
        <label for="{{ $id }}">{{ $label ?? $title }}</label>
        @if ($errors->has($title))
            <span class="help-block">
                <strong>{{ $errors->first($title) }}</strong>
            </span>
        @endif
        
        <textarea
            class="form-control form-textarea"
            id="{{ $id }}"
            name="{{ $title }}">{{ $value ? $value : old($title) }}</textarea>
    </div>
	<br>