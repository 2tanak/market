@php
    $parentCategories = \Modules\Adverts\Model\Category\Model::query()
        ->when($model?->id, fn ($query) => $query->where('id', '!=', $model->id))
        ->orderBy('name')
        ->pluck('name', 'id');

    $selectedParent = old('parent_id', $model->parent_id);

    $attributeOptions = $model->get_attr();
    $oldAttributes = old('attribute_ids');
    if (is_array($oldAttributes)) {
        $selectedAttributes = array_values(array_intersect_key($attributeOptions, array_flip($oldAttributes)));
    } else {
        $selectedAttributes = $model?->exists
            ? $model->attributes()->pluck('attributes.name')->toArray()
            : [];
    }
@endphp

<div class="admin-form">
    @include('admin::components.input', [
        'title' => 'name',
        'label' => __('adverts::form.categories.name'),
        'value' => old('name', $model->name),
        'placeholder' => __('adverts::form.categories.name_placeholder'),
        'maxlength' => 255,
    ])

    @include('admin::components.input', [
        'title' => 'slug',
        'label' => __('adverts::form.categories.slug'),
        'value' => old('slug', $model->slug),
        'placeholder' => __('adverts::form.categories.slug_placeholder'),
        'maxlength' => 255,
    ])

    <div class="form-group">
        <label for="parent_id">@lang('adverts::form.categories.parent')</label>
        @if ($errors->has('parent_id'))
            <span class="help-block">
                <strong>{{ $errors->first('parent_id') }}</strong>
            </span>
        @endif
        <select name="parent_id" id="parent_id" class="form-select">
            <option value="">@lang('adverts::form.categories.no_parent')</option>
            @foreach ($parentCategories as $catId => $catName)
                <option value="{{ $catId }}" {{ (string) $selectedParent === (string) $catId ? 'selected' : '' }}>
                    {{ $catName }}
                </option>
            @endforeach
        </select>
    </div>
    <br>

    @include('admin::components.select', [
        'title' => 'attribute_ids[]',
        'label' => __('adverts::form.categories.attributes'),
        'id' => 'attributes',
        'class' => 'form-select',
        'multiple' => true,
        'placeholder' => __('adverts::form.categories.attributes_placeholder'),
        'option' => $attributeOptions,
        'value' => $selectedAttributes,
    ])
</div>
