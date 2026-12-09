<div class="admin-form">
    @include('admin::components.input', [
        'title' => 'title',
        'value' => old('title', $model->title),
        'placeholder' => 'Заголовок...',
        'maxlength' => 255,
    ])

    <div id="app">
        <div>
            <label for="ads_category_id"><b>Category</b></label>
            @if ($errors->has('ads_category_id'))
                <span class="help-block">
                    <strong style="color:#a94442">{{ $errors->first('ads_category_id') }}</strong>
                </span>
            @endif
            <!-- При изменении стреляем событием, которое поймает наш SFC-компонент -->
            <select
                name="ads_category_id"
                id="ads_category_id"
                class="form-select"
                onchange="window.dispatchEvent(new CustomEvent('category-changed', {detail: this.value}))">
                <option value="">-- Выберите категорию --</option>
                @foreach ($model->getCategories() as $id => $name)
                    <option value="{{ $id }}" {{ (string) $model->getSelectedCategory() === (string) $id ? 'selected' : '' }}>
                        {{ $name }}
                    </option>
                @endforeach
            </select>
        </div>

        <!-- Лоадер на время загрузки динамических характеристик -->
        <div id="dynamic-attributes-loader" class="attributes-loader" style="display: none;">
            <span class="attributes-loader__spinner" aria-hidden="true"></span>
            <span class="attributes-loader__text">Загрузка характеристик...</span>
        </div>

        <!-- Сюда Vue 3 смонтирует наш изолированный SFC-компонент -->
        <div
            id="dynamic-attributes-root"
            data-saved="{{ json_encode(old('properties', $model->properties ?? null)) }}"
            data-errors="{{ json_encode($errors->getMessages()) }}">
            <admin-listing-create></admin-listing-create>
        </div>

        <!-- Общий блок вывода ошибок для динамических характеристик -->
        @if ($errors->has('properties.*'))
            <div class="alert alert-danger-light adverts-properties-errors">
                <p class="adverts-properties-errors__title"><b>Пожалуйста, исправьте ошибки в характеристиках:</b></p>
                <ul class="adverts-properties-errors__list">
                    @foreach ($errors->get('properties.*') as $propertyErrors)
                        @foreach ($propertyErrors as $error)
                            <li class="adverts-properties-errors__item">{{ $error }}</li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif
		
        <div id="real-estate-property-rooms-block"
             class="form-group"
             style="margin-top: 15px; {{ $model->isRealEstateCategory() ? '' : 'display: none;' }}">
            <admin-property-rooms
                :model-value="{{ json_encode($model->getFormPropertyTypes()) }}"
                :room-types="{{ json_encode($model->getRoomTypesList()) }}"
            ></admin-property-rooms>
        </div>
    </div>

    @if ($model->getFeatureCategories()->isNotEmpty())
        <div id="real-estate-features-block"
             class="form-group adverts-features"
             style="{{ $model->isRealEstateCategory() ? '' : 'display: none;' }}">
            <label><b>Удобства и оснащение</b></label>

            @foreach ($model->getFeatureCategories() as $fCat)
                @if ($fCat->features->isNotEmpty())
                    <div class="adverts-features__card">
                        <div class="adverts-features__title">{{ $fCat->name }}</div>
                        <div class="adverts-features__list">
                            @foreach ($fCat->features as $feat)
                                <label class="adverts-features__item">
                                    <input type="checkbox"
                                           name="features[]"
                                           value="{{ $feat->id }}"
                                           {{ $model->hasFeature($feat->id) ? 'checked' : '' }}>
                                    <span>{{ $feat->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    <script>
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
        <label for="price">price</label>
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
            placeholder="Цена..."
            value="{{ old('price', $model->price) }}">
    </div>
    <br>

    <div class="form-group">
        <label for="status">status</label>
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
        'value' => old('description', $model->description),
        'id' => 'editor',
    ])
</div>
