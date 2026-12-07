@extends('adverts::layouts.public')

@section('content')
    @php
        $statusLabels = [
            'active' => 'Активно',
            'draft' => 'Черновик',
            'archived' => 'В архиве',
            'moderation' => 'На модерации',
            'closed' => 'Закрыто',
        ];
        $statusText = $statusLabels[$listing->status] ?? ($listing->status ?: 'Не указан');

        $files = $listing->files ?? collect();
        $images = $files->filter(fn ($file) => str_starts_with((string) $file->mime_type, 'image/'));
        $otherFiles = $files->reject(fn ($file) => str_starts_with((string) $file->mime_type, 'image/'));
    @endphp

    <div class="advert-page">
        <div class="advert-top">
            <div class="advert-top__left">
                <h1 class="advert-title">{{ $listing->title }}</h1>
                <div class="advert-meta">
                    <span class="advert-meta__item">№ {{ $listing->id }}</span>

                    @if ($listing->category)
                        <span class="advert-meta__sep">•</span>
                        <a href="{{ route('adverts.category', $listing->category) }}" class="advert-meta__link">
                            {{ $listing->category->name }}
                        </a>
                    @endif

                    @if ($listing->created_at)
                        <span class="advert-meta__sep">•</span>
                        <span class="advert-meta__item">Опубликовано: {{ $listing->created_at->format('d.m.Y H:i') }}</span>
                    @endif

                    @if ($listing->updated_at && $listing->updated_at->ne($listing->created_at))
                        <span class="advert-meta__sep">•</span>
                        <span class="advert-meta__item">Обновлено: {{ $listing->updated_at->format('d.m.Y H:i') }}</span>
                    @endif
                </div>
            </div>

            <div class="advert-top__right">
                <span class="advert-status advert-status--{{ $listing->status ?? 'default' }}">
                    {{ $statusText }}
                </span>
            </div>
        </div>

        <div class="advert-layout">
            {{-- Левая колонка: галерея, характеристики, описание, вложения --}}
            <div class="advert-main">
                {{-- Галерея / фото --}}
                <section class="advert-card advert-gallery">
                    @if ($images->count())
                        @php
                            $firstImage = $images->first();
                            $mainPath = $firstImage->large_path ?: $firstImage->medium_path ?: $firstImage->original_path;
                        @endphp
                        <div class="advert-gallery__main">
                            <img src="{{ $mainPath }}" alt="{{ $firstImage->description ?: $listing->title }}">
                        </div>

                        @if ($images->count() > 1)
                            <div class="advert-gallery__thumbs">
                                @foreach ($images as $image)
                                    @php
                                        $thumbPath = $image->small_path ?: $image->medium_path ?: $image->original_path;
                                        $fullPath = $image->large_path ?: $image->original_path;
                                    @endphp
                                    <a href="{{ $fullPath }}" target="_blank" rel="noopener" class="advert-gallery__thumb">
                                        <img src="{{ $thumbPath }}" alt="{{ $image->description ?: $listing->title }}">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <div class="advert-gallery__placeholder">
                            <span>Фотографии не добавлены</span>
                        </div>
                    @endif
                </section>

                {{-- Характеристики (properties) --}}
                <section class="advert-card">
                    <h2 class="advert-section-title">Характеристики</h2>

                    @if (!empty($listing->properties) && is_array($listing->properties))
                        <dl class="advert-props">
                            @foreach ($listing->properties as $key => $val)
                                @php
                                    $label = $attributeLabels[$key] ?? $key;
                                    if (is_bool($val)) {
                                        $displayValue = $val ? 'Да' : 'Нет';
                                    } elseif (is_array($val)) {
                                        $displayValue = implode(', ', array_filter($val, fn ($v) => $v !== null && $v !== ''));
                                    } else {
                                        $displayValue = (string) $val;
                                    }
                                @endphp

                                @if ($displayValue !== '')
                                    <div class="advert-props__row">
                                        <dt class="advert-props__term">{{ $label }}</dt>
                                        <dd class="advert-props__value">{{ $displayValue }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    @else
                        <p class="advert-muted">Характеристики не указаны.</p>
                    @endif
                </section>

                {{-- Описание --}}
                <section class="advert-card">
                    <h2 class="advert-section-title">Описание</h2>

                    @if (!empty($listing->description))
                        <div class="advert-description">
                            {!! nl2br(e(strip_tags($listing->description))) !!}
                        </div>
                    @else
                        <p class="advert-muted">Описание отсутствует.</p>
                    @endif
                </section>

                {{-- Прикреплённые файлы (если есть не-изображения) --}}
                @if ($otherFiles->count())
                    <section class="advert-card">
                        <h2 class="advert-section-title">Прикреплённые файлы</h2>
                        <ul class="advert-files">
                            @foreach ($otherFiles as $file)
                                <li class="advert-files__item">
                                    <a href="{{ $file->original_path }}" target="_blank" rel="noopener" class="advert-files__link">
                                        {{ $file->original_name ?: basename((string) $file->original_path) }}
                                    </a>
                                    @if ($file->size)
                                        <span class="advert-files__meta">
                                            ({{ number_format($file->size / 1024, 1, '.', ' ') }} КБ)
                                        </span>
                                    @endif
                                    @if ($file->description)
                                        <div class="advert-files__desc">{{ $file->description }}</div>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            {{-- Правая колонка: цена, автор, данные категории и навигация --}}
            <aside class="advert-sidebar">
                <div class="advert-card advert-price-box">
                    <div class="advert-price">
                        @if ($listing->price !== null)
                            {{ number_format((int) $listing->price, 0, '.', ' ') }} ₸
                        @else
                            Договорная
                        @endif
                    </div>

                    @if (!empty($listing->properties['city']))
                        <div class="advert-location">
                            Город: <strong>{{ $listing->properties['city'] }}</strong>
                        </div>
                    @endif
                </div>

                <div class="advert-card advert-seller">
                    <h3 class="advert-sidebar-title">Продавец</h3>

                    @if ($listing->user)
                        <div class="advert-seller__name">{{ $listing->user->name }}</div>
                        @if ($listing->user->email)
                            <div class="advert-seller__info">{{ $listing->user->email }}</div>
                        @endif
                        @if ($listing->user->created_at)
                            <div class="advert-seller__info">
                                На сайте с {{ $listing->user->created_at->format('d.m.Y') }}
                            </div>
                        @endif
                    @else
                        <p class="advert-muted">Информация о продавце не указана.</p>
                    @endif
                </div>

                <div class="advert-card advert-details-box">
                    <h3 class="advert-sidebar-title">Сведения об объявлении</h3>
                    <ul class="advert-details-list">
                        <li>
                            <span>ID объявления:</span>
                            <strong>#{{ $listing->id }}</strong>
                        </li>
                        <li>
                            <span>Статус:</span>
                            <strong>{{ $statusText }}</strong>
                        </li>
                        @if ($listing->category)
                            <li>
                                <span>Категория:</span>
                                <a href="{{ route('adverts.category', $listing->category) }}" class="advert-details-link">
                                    {{ $listing->category->name }}
                                </a>
                            </li>
                        @endif
                        @if ($listing->created_at)
                            <li>
                                <span>Создано:</span>
                                <strong>{{ $listing->created_at->format('d.m.Y H:i') }}</strong>
                            </li>
                        @endif
                        @if ($listing->updated_at)
                            <li>
                                <span>Обновлено:</span>
                                <strong>{{ $listing->updated_at->format('d.m.Y H:i') }}</strong>
                            </li>
                        @endif
                    </ul>
                </div>

                @if ($listing->category)
                    <a href="{{ route('adverts.category', $listing->category) }}" class="advert-back-btn">
                        ← Вернуться в «{{ $listing->category->name }}»
                    </a>
                @endif
            </aside>
        </div>
    </div>
@endsection
