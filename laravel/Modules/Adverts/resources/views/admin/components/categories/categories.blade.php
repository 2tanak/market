<div class="adverts-category-accordion">
    <div id="category-accordion-toggle" class="adverts-category-accordion__header">
        <span class="adverts-category-accordion__arrow" aria-hidden="true">
            <svg width="14" height="14" viewBox="0 0 12 12" fill="none">
                <path d="M2.5 4.5L6 8L9.5 4.5" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </span>
        <span class="adverts-category-accordion__title">@lang('adverts::form.adverts.categories_accordion')</span>
    </div>

    <div id="category-accordion-body" class="adverts-category-accordion__body" style="display: none;">
        <div>
            <label for="ads_category_id"><b>@lang('adverts::form.adverts.category')</b></label>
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
                <option value="">@lang('adverts::form.adverts.select_category')</option>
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
            <span class="attributes-loader__text">@lang('adverts::form.adverts.loading_attributes')</span>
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
                <p class="adverts-properties-errors__title"><b>@lang('adverts::form.adverts.properties_errors_title')</b></p>
                <ul class="adverts-properties-errors__list">
                    @foreach ($errors->get('properties.*') as $propertyErrors)
                        @foreach ($propertyErrors as $error)
                            <li class="adverts-properties-errors__item">{{ $error }}</li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</div>
