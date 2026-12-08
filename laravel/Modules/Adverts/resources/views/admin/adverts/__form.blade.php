@php
     $categories = \Modules\Adverts\Model\Category\Model::orderBy('name')->pluck('name', 'id');
    $selectedCategory = old('ads_category_id', $model->ads_category_id);
    $selectedStatus = old('status', $model->status ?: 'active');
    $statuses = [
        'active' => 'Активно',
        'inactive' => 'Неактивно',
        'sold' => 'Продано',
    ];
@endphp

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
      <strong style='color:#a94442'>{{ $errors->first('ads_category_id') }}</strong>
    </span>
    @endif
    <!-- При изменении стреляем событием, которое поймает наш SFC-компонент -->
       <select 
		  name="ads_category_id" 
		  id="ads_category_id" 
		  class="form-select" 
		  onchange="window.dispatchEvent(new CustomEvent('category-changed', {detail: this.value}))">
      <option value="">-- Выберите категорию --</option>
      @foreach($categories as $id => $name)
        <option value="{{ $id }}" {{ (isset($model->ads_category_id) && $model->ads_category_id == $id) ? 'selected' : (old('ads_category_id') == $id? 'selected' : '') }}>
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
	
	
	<!-- НАДЁЖНЫЙ ОБЩИЙ БЛОК ВЫВОДА ОШИБКИ ДЛЯ ДИНАМИЧЕСКИХ ХАРАКТЕРИСТИК -->
@if ($errors->has('properties.*'))
  <div class="alert alert-danger-light" style="margin-top: 15px; padding: 10px; border-left: 3px solid #a94442; background-color: #fdf7f7;">
    <p style="margin-bottom: 5px; color: #a94442;"><b>Пожалуйста, исправьте ошибки в характеристиках:</b></p>
    <ul style="margin-bottom: 0; padding-left: 20px;">
      @foreach ($errors->get('properties.*') as $propertyErrors)
        @foreach ($propertyErrors as $error)
          <li style="color: #a94442; font-weight: bold;">{{ $error }}</li>
        @endforeach
      @endforeach
    </ul>
  </div>
@endif
	
    </div>

    @php
        $featureCategories = \Modules\Adverts\Model\FeatureCategory\Model::with('features')
            ->orderBy('sort_order')
            ->get();

        $selectedFeatures = old(
            'features',
            $model?->exists ? $model->features()->pluck('features.id')->toArray() : []
        );
    @endphp

    @if ($featureCategories->isNotEmpty())
        <div id="real-estate-features-block"
             class="form-group"
             style="margin-top: 15px; {{ (int) $selectedCategory === 3 ? '' : 'display: none;' }}">
            <label><b>Удобства и оснащение</b></label>

            @foreach ($featureCategories as $fCat)
                @if ($fCat->features->isNotEmpty())
                    <div style="margin-top: 10px; padding: 12px; border: 1px solid #cbd5e1; border-radius: 6px; background: #fff;">
                        <div style="font-weight: 600; margin-bottom: 8px; color: #334155;">{{ $fCat->name }}</div>
                        <div style="display: flex; flex-wrap: wrap; gap: 14px;">
                            @foreach ($fCat->features as $feat)
                                <label style="font-weight: 400; display: inline-flex; align-items: center; gap: 6px; margin: 0; cursor: pointer;">
                                    <input type="checkbox"
                                           name="features[]"
                                           value="{{ $feat->id }}"
                                           {{ in_array($feat->id, $selectedFeatures) ? 'checked' : '' }}>
                                    <span>{{ $feat->name }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            @endforeach
        </div>

        <script>
            window.addEventListener('category-changed', function (event) {
                const block = document.getElementById('real-estate-features-block');
                if (block) {
                    block.style.display = String(event.detail) === '3' ? 'block' : 'none';
                }
            });
        </script>
    @endif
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
            @foreach ($statuses as $statusKey => $statusLabel)
                <option value="{{ $statusKey }}" {{ (string) $selectedStatus === (string) $statusKey ? 'selected' : '' }}>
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

<style>
    .attributes-loader {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-top: 14px;
        padding: 10px 14px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        background-color: #f8fafc;
        color: #475569;
        font-size: 14px;
    }

    .attributes-loader__spinner {
        width: 18px;
        height: 18px;
        border: 2px solid #cbd5e1;
        border-top-color: #2563eb;
        border-radius: 50%;
        animation: attributes-loader-spin 0.7s linear infinite;
        flex-shrink: 0;
    }

    @keyframes attributes-loader-spin {
        to {
            transform: rotate(360deg);
        }
    }
</style>
