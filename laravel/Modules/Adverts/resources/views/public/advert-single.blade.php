@extends('adverts::layouts.public')

@section('content')
    @php
        $statusLabels = array_merge([
            'draft' => 'Черновик',
            'archived' => 'В архиве',
            'moderation' => 'На модерации',
            'closed' => 'Закрыто',
        ], $listing->getStatuses());
        $statusText = $statusLabels[$listing->status] ?? ($listing->status ?: 'Не указан');

        $files = $listing->files ?? collect();
        $images = $files->filter(fn ($file) => str_starts_with((string) $file->mime_type, 'image/'));
        $otherFiles = $files->reject(fn ($file) => str_starts_with((string) $file->mime_type, 'image/'));

        $seller = $listing->user;
        $sellerFullName = $seller ? trim(($seller->first_name ?? '') . ' ' . ($seller->last_name ?? '')) : '';
        $sellerName = $sellerFullName ?: ($seller->name ?? ($listing->properties['landlord_name'] ?? 'Арендодатель'));
        $sellerPhoneRaw = $seller->phone ?? ($listing->properties['phone'] ?? '');
        $sellerPhoneMasked = $sellerPhoneRaw
            ? mb_substr($sellerPhoneRaw, 0, 5) . ' XXX XX XX'
            : 'Телефон не указан';
        $sellerLanguages = $listing->properties['languages'] ?? ($seller->languages ?? null);

        if (!isset($groupedFeatures)) {
            $rawFeatures = $listing->features ?? collect();
            $groupedFeatures = $rawFeatures->isNotEmpty()
                ? $rawFeatures->groupBy(fn ($f) => $f->category->name ?? $f->category_name ?? 'Основные удобства')
                : collect();
        }

        $propertyTypes = $listing->children ?? collect();

        $reviewsList = $reviews ?? ($listing->reviews ?? collect());
        $reviewsCount = method_exists($reviewsList, 'total') ? $reviewsList->total() : $reviewsList->count();
        $averageRating = $listing->rating_avg
            ?? ($reviewsList->count() ? round($reviewsList->avg('rating'), 1) : null);

        $hasInquiryRoute = \Illuminate\Support\Facades\Route::has('adverts.inquiry');
        $inquiryActionUrl = $hasInquiryRoute ? route('adverts.inquiry', $listing) : null;
        $hasReviewRoute = \Illuminate\Support\Facades\Route::has('adverts.reviews.store');
        $reviewActionUrl = $hasReviewRoute ? route('adverts.reviews.store', $listing) : null;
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

                    @if ($averageRating)
                        <span class="advert-meta__sep">•</span>
                        <span class="advert-meta__rating">
                            ★ {{ number_format((float) $averageRating, 1) }}
                            <span class="advert-meta__rating-count">({{ $reviewsCount }})</span>
                        </span>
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
            {{-- Основная колонка --}}
            <div class="advert-main">
                {{-- Галерея --}}
                <section class="advert-card advert-gallery">
                    @if ($images->count())
                        @php
                            $firstImage = $images->first();
                            $mainPath = $firstImage->large_path ?: $firstImage->medium_path ?: $firstImage->original_path;
                            $mainUrl = $mainPath ? \Illuminate\Support\Facades\Storage::disk($firstImage->disk ?: 'public')->url($mainPath) : '';
                        @endphp

                        <div class="advert-gallery__main">
                            <img src="{{ $mainUrl }}" alt="{{ $firstImage->description ?: $listing->title }}">
                        </div>

                        @if ($images->count() > 1)
                            <div class="advert-gallery__thumbs">
                                @foreach ($images as $image)
                                    @php
                                        $thumbPath = $image->small_path ?: $image->medium_path ?: $image->original_path;
                                        $fullPath = $image->large_path ?: $image->original_path;
                                        $imageDisk = \Illuminate\Support\Facades\Storage::disk($image->disk ?: 'public');
                                        $thumbUrl = $thumbPath ? $imageDisk->url($thumbPath) : '';
                                        $fullUrl = $fullPath ? $imageDisk->url($fullPath) : '';
                                    @endphp
                                    <a href="{{ $fullUrl }}" target="_blank" rel="noopener" class="advert-gallery__thumb">
                                        <img src="{{ $thumbUrl }}" alt="{{ $image->description ?: $listing->title }}">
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

                {{-- Характеристики --}}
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

                {{-- Описание и бейджи условий --}}
                <section class="advert-card">
                    <div class="advert-section-header">
                        <h2 class="advert-section-title">Описание</h2>

                        <div class="advert-badges">
                            @if (!empty($listing->properties['is_superhost']))
                                <span class="advert-badge advert-badge--gold">★ Проверенный владелец</span>
                            @endif
                            @if (!empty($listing->properties['rent_min']))
                                <span class="advert-badge advert-badge--neutral">
                                    Мин. аренда: от {{ $listing->properties['rent_min'] }} дн.
                                </span>
                            @endif
                            @if (!empty($listing->properties['incl_vat']))
                                <span class="advert-badge advert-badge--green">С учётом НДС</span>
                            @endif
                        </div>
                    </div>

                    @if (!empty($listing->description))
                        <div class="advert-description">
                            {!! nl2br(e(strip_tags($listing->description))) !!}
                        </div>
                    @else
                        <p class="advert-muted">Описание отсутствует.</p>
                    @endif
                </section>

                {{-- Типы размещения и комнаты --}}
                @if ($propertyTypes->isNotEmpty())
                    <section class="advert-card">
                        <h2 class="advert-section-title">Типы размещения и комнаты</h2>

                        <div class="advert-rooms">
                            @foreach ($propertyTypes as $propertyType)
                                <div class="advert-rooms__type">
                                    <div class="advert-rooms__type-header">
                                        <div class="advert-rooms__type-info">
                                            <h3 class="advert-rooms__type-title">
                                                {{ $propertyType->title ?: ($propertyType->roomType?->name ?? 'Тип размещения') }}
                                            </h3>
                                            <div class="advert-rooms__meta">
                                                @if ($propertyType->roomType?->name && $propertyType->title !== $propertyType->roomType->name)
                                                    <span>{{ $propertyType->roomType->name }}</span>
                                                @endif
                                            </div>
                                            @if (!empty($propertyType->description))
                                                <div class="advert-rooms__item-desc">{{ strip_tags($propertyType->description) }}</div>
                                            @endif
                                        </div>

                                        @if ($propertyType->price !== null)
                                            <div class="advert-rooms__price">
                                                {{ number_format((int) $propertyType->price, 0, '.', ' ') }} ₸
                                            </div>
                                        @endif
                                    </div>

                                    @if ($propertyType->rooms->isNotEmpty())
                                        <div class="advert-rooms__list">
                                            @foreach ($propertyType->rooms as $room)
                                                <div class="advert-rooms__item">
                                                    <div class="advert-rooms__item-main">
                                                        <div class="advert-rooms__item-name">{{ $room->name }}</div>
                                                        @if (!empty($room->description))
                                                            <div class="advert-rooms__item-desc">{{ $room->description }}</div>
                                                        @endif
                                                        <div class="advert-rooms__meta">
                                                            @if ($room->num)
                                                                <span>Кол-во: {{ $room->num }}</span>
                                                            @endif
                                                            @if ($room->persons)
                                                                <span>До {{ $room->persons }} чел.</span>
                                                            @endif
                                                        </div>
                                                    </div>

                                                    @if ($room->price !== null)
                                                        <div class="advert-rooms__item-price">
                                                            {{ number_format((int) $room->price, 0, '.', ' ') }} ₸
                                                        </div>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Удобства и оснащение --}}
                @if ($groupedFeatures->isNotEmpty())
                    <section class="advert-card">
                        <h2 class="advert-section-title">Удобства и оснащение</h2>

                        <div class="advert-facilities">
                            @foreach ($groupedFeatures as $categoryName => $categoryFeatures)
                                <div class="advert-facilities__group">
                                    <h3 class="advert-facilities__cat-title">{{ $categoryName }}</h3>
                                    <ul class="advert-facilities__list">
                                        @foreach ($categoryFeatures as $feature)
                                            <li class="advert-facilities__item">
                                                @if (!empty($feature->picture))
                                                    <img src="{{ $feature->picture }}" alt="" class="advert-facilities__icon">
                                                @else
                                                    <svg class="advert-facilities__check" width="16" height="16" viewBox="0 0 16 16" fill="none">
                                                        <circle cx="8" cy="8" r="8" fill="#E8F5E9"/>
                                                        <path d="M5 8.2L7 10.2L11.2 6" stroke="#2E7D32" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>
                                                    </svg>
                                                @endif
                                                <span>{{ $feature->name }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Прикреплённые файлы --}}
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

                {{-- Карточка арендодателя --}}
                <section class="seller-contact-card" id="seller-contact-card">
                    <div class="seller-contact-card__info">
                        <div class="seller-contact-card__heading">Связаться с арендодателем</div>

                        <div class="seller-contact-card__profile">
                            <div class="seller-contact-card__avatar">
                                <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="32" cy="32" r="32" fill="#E5E9EC"/>
                                    <circle cx="32" cy="25" r="11" fill="#95A5A6"/>
                                    <path d="M13 54C16.5 44.5 23.5 40 32 40C40.5 40 47.5 44.5 51 54" fill="#4A6569"/>
                                </svg>
                            </div>

                            <div class="seller-contact-card__details">
                                <div class="seller-contact-card__name">{{ $sellerName }}</div>

                                @if ($seller && $seller->created_at)
                                    <div class="seller-contact-card__meta">
                                        на сайте с {{ $seller->created_at->translatedFormat('F Y') }} г.
                                    </div>
                                @endif

                                @if ($sellerLanguages)
                                    <div class="seller-contact-card__langs">
                                        Языки общения:
                                        <strong>
                                            {{ is_array($sellerLanguages) ? implode(', ', $sellerLanguages) : $sellerLanguages }}
                                        </strong>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="seller-contact-card__actions">
                        <div class="seller-contact-card__btns-group">
                            @if ($listing->user_id && auth()->id() !== $listing->user_id)
                                <a
                                    href="{{ route('chat', ['user_partner' => $listing->user_id, 'listing_id' => $listing->id]) }}"
                                    class="seller-contact-card__btn-msg"
                                >
                                    Сообщение
                                </a>
                            @endif

                            @if ($hasInquiryRoute)
                                <button
                                    type="button"
                                    class="seller-contact-card__btn-inquiry"
                                    data-open-inquiry-modal
                                >
                                    Оставить заявку
                                </button>
                            @endif
                        </div>

                        <div class="seller-contact-card__phone-row">
                            <div class="seller-contact-card__phone-left">
                                <span class="seller-contact-card__phone-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                    </svg>
                                </span>
                                <span
                                    class="seller-contact-card__phone-num"
                                    id="js-seller-phone"
                                    data-full-phone="{{ $sellerPhoneRaw }}"
                                >
                                    {{ $sellerPhoneMasked }}
                                </span>
                            </div>

                            @if ($sellerPhoneRaw)
                                <button
                                    type="button"
                                    class="seller-contact-card__btn-show"
                                    id="js-show-phone-btn"
                                >
                                    показать
                                </button>
                            @endif
                        </div>
                    </div>
                </section>

                {{-- Отзывы и форма добавления --}}
                @if ($reviewsList->count() || $hasReviewRoute)
                <section class="advert-card advert-reviews" id="reviews-section">
                    <div class="advert-reviews__header">
                        <div class="advert-reviews__title-wrap">
                            <h2 class="advert-section-title">Отзывы</h2>
                            @if ($averageRating)
                                <span class="advert-reviews__score-badge">
                                    ★ {{ number_format((float) $averageRating, 1) }}
                                    <small>({{ $reviewsCount }})</small>
                                </span>
                            @endif
                        </div>

                        @if ($hasReviewRoute)
                            <button
                                type="button"
                                class="advert-reviews__toggle-btn"
                                id="js-toggle-review-form"
                            >
                                Написать отзыв
                            </button>
                        @endif
                    </div>

                    @if ($hasReviewRoute)
                    <div class="advert-review-form-wrap" id="js-review-form-wrap" hidden>
                        <form action="{{ $reviewActionUrl }}" method="POST" class="advert-form" id="js-review-form">
                            @csrf
                            <input type="hidden" name="listing_id" value="{{ $listing->id }}">

                            <div class="advert-form__row">
                                <label class="advert-form__label">Ваша оценка *</label>
                                <div class="advert-star-picker" id="js-star-picker" role="radiogroup" aria-label="Оценка от 1 до 5">
                                    <input type="hidden" name="rating" id="js-rating-input" value="5" required>
                                    @for ($star = 1; $star <= 5; $star++)
                                        <button
                                            type="button"
                                            class="advert-star-picker__btn is-active"
                                            data-value="{{ $star }}"
                                            aria-label="Оценка {{ $star }}"
                                        >
                                            ★
                                        </button>
                                    @endfor
                                    <span class="advert-star-picker__hint" id="js-rating-label">Отлично (5/5)</span>
                                </div>
                            </div>

                            <div class="advert-form__grid advert-form__grid--2">
                                <div class="advert-form__group">
                                    <label class="advert-form__label" for="review-author-name">Ваше имя *</label>
                                    <input
                                        type="text"
                                        id="review-author-name"
                                        name="name"
                                        class="advert-form__input"
                                        value="{{ auth()->user()->name ?? '' }}"
                                        placeholder="Как к вам обращаться"
                                        required
                                    >
                                </div>

                                <div class="advert-form__group">
                                    <label class="advert-form__label" for="review-title">Заголовок отзыва *</label>
                                    <input
                                        type="text"
                                        id="review-title"
                                        name="title"
                                        class="advert-form__input"
                                        placeholder="Например: Чистая квартира, удобное расположение"
                                        required
                                    >
                                </div>
                            </div>

                            <div class="advert-form__group">
                                <label class="advert-form__label" for="review-body">Комментарий *</label>
                                <textarea
                                    id="review-body"
                                    name="description"
                                    rows="4"
                                    class="advert-form__textarea"
                                    placeholder="Расскажите о впечатлениях от проживания и общения с владельцем"
                                    required
                                ></textarea>
                            </div>

                            <div class="advert-form__status" id="js-review-status" hidden></div>

                            <div class="advert-form__actions">
                                <button type="submit" class="advert-btn advert-btn--primary">
                                    Отправить отзыв
                                </button>
                                <button type="button" class="advert-btn advert-btn--ghost" id="js-cancel-review-form">
                                    Отмена
                                </button>
                            </div>
                        </form>
                    </div>
                    @endif

                    @if ($reviewsList->count())
                        <div class="advert-reviews__list">
                            @foreach ($reviewsList as $review)
                                <article class="advert-review-item">
                                    <div class="advert-review-item__top">
                                        <div>
                                            <div class="advert-review-item__author">{{ $review->name }}</div>
                                            @if (!empty($review->title))
                                                <div class="advert-review-item__title">{{ $review->title }}</div>
                                            @endif
                                        </div>

                                        <div class="advert-review-item__meta">
                                            <div class="advert-review-item__stars" aria-label="Оценка {{ $review->rating }} из 5">
                                                @for ($i = 1; $i <= 5; $i++)
                                                    <span class="{{ $i <= (int) $review->rating ? 'is-filled' : '' }}">★</span>
                                                @endfor
                                            </div>
                                            @if ($review->created_at)
                                                <time class="advert-review-item__date">
                                                    {{ $review->created_at->format('d.m.Y') }}
                                                </time>
                                            @endif
                                        </div>
                                    </div>

                                    <p class="advert-review-item__text">
                                        {{ $review->description ?? $review->comment }}
                                    </p>
                                </article>
                            @endforeach
                        </div>

                        @if (method_exists($reviewsList, 'links'))
                            <div class="advert-reviews__pagination">
                                {{ $reviewsList->links() }}
                            </div>
                        @endif
                    @else
                        <p class="advert-muted advert-reviews__empty">
                            Пока нет отзывов об этом объекте. Станьте первым, кто поделится впечатлением!
                        </p>
                    @endif
                </section>
                @endif
            </div>

            {{-- Сайдбар --}}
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

                    @if ($hasInquiryRoute)
                        <button
                            type="button"
                            class="advert-btn advert-btn--primary advert-btn--block"
                            data-open-inquiry-modal
                        >
                            Запросить бронирование
                        </button>
                    @elseif ($listing->user_id && auth()->id() !== $listing->user_id)
                        <a
                            href="{{ route('chat', ['user_partner' => $listing->user_id, 'listing_id' => $listing->id]) }}"
                            class="advert-btn advert-btn--primary advert-btn--block"
                        >
                            Написать арендодателю
                        </a>
                    @else
                        <a
                            href="#seller-contact-card"
                            class="advert-btn advert-btn--primary advert-btn--block"
                        >
                            Связаться с арендодателем
                        </a>
                    @endif
                </div>

                <div class="advert-card advert-seller">
                    <h3 class="advert-sidebar-title">Арендодатель</h3>

                    @if ($listing->user)
                        <div class="advert-seller__name">{{ $sellerName }}</div>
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

    {{-- Модальное окно заявки на аренду --}}
    @if ($hasInquiryRoute)
    <div class="advert-modal" id="js-inquiry-modal" aria-hidden="true" hidden>
        <div class="advert-modal__backdrop" data-close-inquiry-modal></div>

        <div class="advert-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="inquiry-modal-title">
            <div class="advert-modal__header">
                <div>
                    <h3 class="advert-modal__title" id="inquiry-modal-title">Заявка на аренду</h3>
                    <p class="advert-modal__subtitle">{{ $listing->title }}</p>
                </div>
                <button type="button" class="advert-modal__close" data-close-inquiry-modal aria-label="Закрыть">&times;</button>
            </div>

            <form action="{{ $inquiryActionUrl }}" method="POST" class="advert-form" id="js-inquiry-form">
                @csrf
                <input type="hidden" name="listing_id" value="{{ $listing->id }}">

                <div class="advert-form__grid advert-form__grid--3">
                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-arrival">Дата заезда *</label>
                        <input
                            type="date"
                            id="inq-arrival"
                            name="arrival_date"
                            class="advert-form__input"
                            min="{{ date('Y-m-d') }}"
                            required
                        >
                    </div>

                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-departure">Дата выезда *</label>
                        <input
                            type="date"
                            id="inq-departure"
                            name="departure_date"
                            class="advert-form__input"
                            min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                            required
                        >
                    </div>

                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-guests">Кол-во человек *</label>
                        <select id="inq-guests" name="guests_count" class="advert-form__input" required>
                            <option value="1">1 человек</option>
                            <option value="2" selected>2 человека</option>
                            <option value="3">3 человека</option>
                            <option value="4">4 человека</option>
                            <option value="5">5 человек</option>
                            <option value="6">6 и более</option>
                        </select>
                    </div>
                </div>

                <div class="advert-form__grid advert-form__grid--2">
                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-name">Ваше имя *</label>
                        <input
                            type="text"
                            id="inq-name"
                            name="name"
                            class="advert-form__input"
                            value="{{ auth()->user()->name ?? '' }}"
                            placeholder="Имя или название компании"
                            required
                        >
                    </div>

                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-phone">Телефон *</label>
                        <input
                            type="tel"
                            id="inq-phone"
                            name="phone"
                            class="advert-form__input"
                            value="{{ auth()->user()->phone ?? '' }}"
                            placeholder="+7 (___) ___-__-__"
                            required
                        >
                    </div>
                </div>

                <div class="advert-form__group">
                    <label class="advert-form__label" for="inq-email">Email (для подтверждения)</label>
                    <input
                        type="email"
                        id="inq-email"
                        name="email"
                        class="advert-form__input"
                        value="{{ auth()->user()->email ?? '' }}"
                        placeholder="name@example.com"
                    >
                </div>

                <div class="advert-form__group">
                    <label class="advert-form__label" for="inq-message">Комментарий к заявке</label>
                    <textarea
                        id="inq-message"
                        name="message"
                        rows="3"
                        class="advert-form__textarea"
                        placeholder="Укажите пожелания по заселению, времени приезда или дополнительные вопросы"
                    ></textarea>
                </div>

                <label class="advert-form__checkbox">
                    <input type="checkbox" name="send_copy" value="1" checked>
                    <span>Отправить копию заявки мне на почту</span>
                </label>

                <div class="advert-form__status" id="js-inquiry-status" hidden></div>

                <div class="advert-form__actions">
                    <button type="submit" class="advert-btn advert-btn--primary advert-btn--block">
                        Отправить заявку арендодателю
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // Показ телефона продавца
            const showPhoneBtn = document.getElementById('js-show-phone-btn');
            const phoneTextEl = document.getElementById('js-seller-phone');
            if (showPhoneBtn && phoneTextEl) {
                showPhoneBtn.addEventListener('click', function () {
                    const fullPhone = phoneTextEl.getAttribute('data-full-phone');
                    if (fullPhone) {
                        const link = document.createElement('a');
                        link.href = 'tel:' + fullPhone.replace(/[^+\d]/g, '');
                        link.textContent = fullPhone;
                        phoneTextEl.replaceChildren(link);
                        showPhoneBtn.remove();
                    }
                });
            }

            // Модальное окно заявки на аренду
            const inquiryModal = document.getElementById('js-inquiry-modal');
            const openModalBtns = document.querySelectorAll('[data-open-inquiry-modal]');
            const closeModalBtns = document.querySelectorAll('[data-close-inquiry-modal]');

            function openInquiryModal() {
                if (!inquiryModal) return;
                inquiryModal.hidden = false;
                inquiryModal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }

            function closeInquiryModal() {
                if (!inquiryModal) return;
                inquiryModal.hidden = true;
                inquiryModal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            }

            openModalBtns.forEach(btn => btn.addEventListener('click', openInquiryModal));
            closeModalBtns.forEach(btn => btn.addEventListener('click', closeInquiryModal));
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && inquiryModal && !inquiryModal.hidden) {
                    closeInquiryModal();
                }
            });

            // Раскрытие формы отзыва и выбор звёзд
            const toggleReviewBtn = document.getElementById('js-toggle-review-form');
            const cancelReviewBtn = document.getElementById('js-cancel-review-form');
            const reviewFormWrap = document.getElementById('js-review-form-wrap');

            if (toggleReviewBtn && reviewFormWrap) {
                toggleReviewBtn.addEventListener('click', function () {
                    reviewFormWrap.hidden = !reviewFormWrap.hidden;
                });
            }
            if (cancelReviewBtn && reviewFormWrap) {
                cancelReviewBtn.addEventListener('click', function () {
                    reviewFormWrap.hidden = true;
                });
            }

            const starPicker = document.getElementById('js-star-picker');
            const ratingInput = document.getElementById('js-rating-input');
            const ratingLabel = document.getElementById('js-rating-label');
            const ratingTitles = {
                1: 'Ужасно (1/5)',
                2: 'Плохо (2/5)',
                3: 'Нормально (3/5)',
                4: 'Хорошо (4/5)',
                5: 'Отлично (5/5)'
            };

            if (starPicker && ratingInput) {
                const stars = starPicker.querySelectorAll('.advert-star-picker__btn');

                function renderStars(count, hoverMode = false) {
                    stars.forEach(btn => {
                        const val = parseInt(btn.getAttribute('data-value'), 10);
                        btn.classList.toggle(hoverMode ? 'is-hovered' : 'is-active', val <= count);
                        if (!hoverMode) {
                            btn.classList.remove('is-hovered');
                        }
                    });
                    if (ratingLabel) {
                        ratingLabel.textContent = ratingTitles[count] || '';
                    }
                }

                stars.forEach(btn => {
                    btn.addEventListener('mouseenter', function () {
                        renderStars(parseInt(btn.getAttribute('data-value'), 10), true);
                    });
                    btn.addEventListener('click', function () {
                        const val = parseInt(btn.getAttribute('data-value'), 10);
                        ratingInput.value = val;
                        renderStars(val, false);
                    });
                });

                starPicker.addEventListener('mouseleave', function () {
                    renderStars(parseInt(ratingInput.value || '5', 10), false);
                });
            }

            // AJAX-отправка форм (заявка и отзыв)
            function bindAjaxForm(formId, statusId, successText) {
                const form = document.getElementById(formId);
                const statusBox = document.getElementById(statusId);
                if (!form || !statusBox) return;

                form.addEventListener('submit', async function (e) {
                    const action = form.getAttribute('action');
                    if (!action || action === '#') return;

                    e.preventDefault();
                    statusBox.hidden = true;
                    statusBox.className = 'advert-form__status';

                    const submitBtn = form.querySelector('[type="submit"]');
                    if (submitBtn) submitBtn.disabled = true;

                    try {
                        const response = await fetch(action, {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json'
                            },
                            body: new FormData(form)
                        });

                        const data = await response.json();

                        if (!response.ok) {
                            const firstError = data.errors
                                ? Object.values(data.errors)[0][0]
                                : (data.message || 'Проверьте правильность заполнения полей.');
                            throw new Error(firstError);
                        }

                        statusBox.textContent = data.message || successText;
                        statusBox.classList.add('is-success');
                        statusBox.hidden = false;
                        form.reset();
                    } catch (err) {
                        statusBox.textContent = err.message || 'Ошибка при отправке формы.';
                        statusBox.classList.add('is-error');
                        statusBox.hidden = false;
                    } finally {
                        if (submitBtn) submitBtn.disabled = false;
                    }
                });
            }

            bindAjaxForm(
                'js-inquiry-form',
                'js-inquiry-status',
                'Заявка отправлена! Арендодатель свяжется с вами в ближайшее время.'
            );
            bindAjaxForm(
                'js-review-form',
                'js-review-status',
                'Спасибо! Ваш отзыв отправлен на модерацию.'
            );
        });
    </script>
@endsection
