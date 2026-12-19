<div class="admin-form">
    @include('admin::components.input', [
        'title' => 'title',
        'label' => __('adverts::form.adverts.title'),
        'value' => old('title', $model->title),
        'placeholder' => __('adverts::form.adverts.title_placeholder'),
        'maxlength' => 255,
    ])

    <div id="app">
        @include('adverts::admin.components.categories.categories')

   <div id="real-estate-property-rooms-block"
     class="form-group"
     style="margin-top: 15px; {{ $model->isRealEstateCategory() ? '' : 'display: none;' }}">
    <admin-property-rooms
        :model-value='@json(old("property_types", $model->getFormPropertyTypes()))'
        :room-types='@json($model->getRoomTypesList())'
    ></admin-property-rooms>
</div>

        @if ($model->getFeatureCategories()->isNotEmpty())
            <div id="real-estate-features-block"
                 class="form-group adverts-features"
                 style="{{ $model->isRealEstateCategory() ? '' : 'display: none;' }}">
                <admin-features
                    :categories="{{ json_encode($model->getFeatureCategories()->toArray()) }}"
                    :selected="{{ json_encode($model->getSelectedFeatures()) }}"
                ></admin-features>
            </div>
        @endif
    </div>

    <script>
        document.addEventListener('click', function (event) {
            const toggle = event.target.closest('#category-accordion-toggle');
            if (!toggle) return;

            const body = document.getElementById('category-accordion-body');
            if (!body) return;

            const isHidden = body.style.display === 'none';
            body.style.display = isHidden ? 'block' : 'none';
            toggle.classList.toggle('is-open', isHidden);
        });

        window.addEventListener('category-changed', function (event) {
            const isRealEstate = String(event.detail) === '3';
            const featuresBlock = document.getElementById('real-estate-features-block');
            if (featuresBlock) {
                featuresBlock.style.display = isRealEstate ? 'block' : 'none';
            }
            const roomsBlock = document.getElementById('real-estate-property-rooms-block');
            if (roomsBlock) {
                roomsBlock.style.display = isRealEstate ? 'block' : 'none';
            }
        });
    </script>
    <br>

    <div class="form-group">
        <label for="price">@lang('adverts::form.adverts.price')</label>
        @if ($errors->has('price'))
            <span class="help-block">
                <strong>{{ $errors->first('price') }}</strong>
            </span>
        @endif
        <input
            type="number"
            min="0"
            class="form-control"
            id="price"
            name="price"
            placeholder="@lang('adverts::form.adverts.price_placeholder')"
            value="{{ old('price', $model->price) }}">
    </div>
    <br>

    <div class="form-group">
        <label for="status">@lang('adverts::form.adverts.status')</label>
        @if ($errors->has('status'))
            <span class="help-block">
                <strong>{{ $errors->first('status') }}</strong>
            </span>
        @endif
        <select name="status" id="status" class="form-select">
            @foreach ($model->getStatuses() as $statusKey => $statusLabel)
                <option value="{{ $statusKey }}" {{ $model->getSelectedStatus() === (string) $statusKey ? 'selected' : '' }}>
                    {{ $statusLabel }}
                </option>
            @endforeach
        </select>
    </div>
    <br>

    @include('admin::components.editor', [
        'title' => 'description',
        'label' => __('adverts::form.adverts.description'),
        'value' => old('description', $model->description),
        'id' => 'editor',
    ])

    @include('admin::components.image', ['model' => $model])

    @include('admin::components.slider', ['model' => $model])
</div>
