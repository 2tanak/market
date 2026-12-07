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
            {{-- Левая колонка: галерея, характеристики, описание, вложения, связь с продавцом --}}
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

                {{-- Связаться с продавцом --}}
                <section class="seller-contact-card">
                    <div class="seller-contact-card__info">
                        <div class="seller-contact-card__heading">Связаться с продавцом</div>

                        <div class="seller-contact-card__profile">
                            <a href="#" class="seller-contact-card__avatar">
                                <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="32" cy="32" r="32" fill="#E5E9EC"/>
                                    <circle cx="32" cy="25" r="11" fill="#95A5A6"/>
                                    <path d="M13 54C16.5 44.5 23.5 40 32 40C40.5 40 47.5 44.5 51 54" fill="#4A6569"/>
                                </svg>
                            </a>

                            <div class="seller-contact-card__details">
                                <a href="#" class="seller-contact-card__name">Меруерт</a>
                                <div class="seller-contact-card__meta">на сайте с февраль 2020 г.</div>
                                <div class="seller-contact-card__meta">Онлайн 26 ноября 2026 г.</div>
                            </div>
                        </div>
                    </div>

                    <div class="seller-contact-card__actions">
					@if ($listing->user_id && auth()->id() !== $listing->user_id)
                        <a href="{{ route('chat', ['user_partner' => $listing->user_id, 'listing_id' => $listing->id]) }}" class="seller-contact-card__btn-msg" style="display: flex; align-items: center; justify-content: center;">
                            Сообщение
                        </a>
                      @endif
                        <div class="seller-contact-card__phone-row">
                            <div class="seller-contact-card__phone-left">
                                <span class="seller-contact-card__phone-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                    </svg>
                                </span>
                                <span class="seller-contact-card__phone-num">xxx xxx xxx</span>
                            </div>

                            <button type="button" class="seller-contact-card__btn-show">
                                показать
                            </button>
                        </div>
                    </div>
                </section>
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