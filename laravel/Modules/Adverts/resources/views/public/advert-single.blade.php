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

        // Данные владельца (поддержка полей из User или properties)
        $seller = $listing->user;
        $sellerName = $seller->name ?? ($listing->properties['landlord_name'] ?? 'Арендодатель');
        $sellerPhoneRaw = $seller->phone ?? ($listing->properties['phone'] ?? '');
        $sellerPhoneMasked = $sellerPhoneRaw
            ? mb_substr($sellerPhoneRaw, 0, 5) . ' XXX XX XX'
            : 'Телефон не указан';
        $sellerLanguages = $listing->properties['languages'] ?? ($seller->languages ?? null);

        // Удобства по категориям: ожидается коллекция/массив вида ['Категория' => collect([Feature, ...])]
        // Если передана плоская коллекция $listing->features с полем category_name — сгруппируем автоматически
        if (!isset($groupedFeatures)) {
            $rawFeatures = $listing->features ?? collect();
            $groupedFeatures = $rawFeatures->isNotEmpty()
                ? $rawFeatures->groupBy(fn ($f) => $f->category->name ?? $f->category_name ?? 'Основные удобства')
                : collect();
        }

        // Отзывы и рейтинг
        $reviewsList = $reviews ?? ($listing->reviews ?? collect());
        $reviewsCount = method_exists($reviewsList, 'total') ? $reviewsList->total() : $reviewsList->count();
        $averageRating = $listing->rating_avg
            ?? ($reviewsList->count() ? round($reviewsList->avg('rating'), 1) : null);

        // Безопасные URL для форм (не упадут до создания роутов)
        $inquiryActionUrl = \Illuminate\Support\Facades\Route::has('adverts.inquiry')
            ? route('adverts.inquiry', $listing)
            : '#';
        $reviewActionUrl = \Illuminate\Support\Facades\Route::has('adverts.reviews.store')
            ? route('adverts.reviews.store', $listing)
            : '#';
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
            {{-- Левая колонка --}}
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

                {{-- 1. ОПИСАНИЕ И УДОБСТВА ПО КАТЕГОРИЯМ (из checkzimmer) --}}
                <section class="advert-card">
                    <div class="advert-section-header">
                        <h2 class="advert-section-title" style="margin-bottom: 0;">Описание</h2>

                        {{-- Бейджи условий (если заполнены в properties) --}}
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
                        <div class="advert-description" style="margin-top: 14px;">
                            {!! nl2br(e(strip_tags($listing->description))) !!}
                        </div>
                    @else
                        <p class="advert-muted" style="margin-top: 14px;">Описание отсутствует.</p>
                    @endif
                </section>

                {{-- Удобства по категориям --}}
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

                {{-- 2. КАРТОЧКА АРЕНДОДАТЕЛЯ + КНОПКА ЗАЯВКИ (из checkzimmer) --}}
                <section class="seller-contact-card">
                    <div class="seller-contact-card__info">
                        <div class="seller-contact-card__heading">Связаться с арендодателем</div>

                        <div class="seller-contact-card__profile">
                            <a href="#" class="seller-contact-card__avatar">
                                <svg viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                                    <circle cx="32" cy="32" r="32" fill="#E5E9EC"/>
                                    <circle cx="32" cy="25" r="11" fill="#95A5A6"/>
                                    <path d="M13 54C16.5 44.5 23.5 40 32 40C40.5 40 47.5 44.5 51 54" fill="#4A6569"/>
                                </svg>
                            </a>

                            <div class="seller-contact-card__details">
                                <a href="#" class="seller-contact-card__name">{{ $sellerName }}</a>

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
                                <a href="{{ route('chat', ['user_partner' => $listing->user_id, 'listing_id' => $listing->id]) }}"
                                   class="seller-contact-card__btn-msg">
                                    Сообщение
                                </a>
                            @endif

                            <button type="button"
                                    class="seller-contact-card__btn-inquiry"
                                    data-open-inquiry-modal>
                                Оставить заявку
                            </button>
                        </div>

                        <div class="seller-contact-card__phone-row">
                            <div class="seller-contact-card__phone-left">
                                <span class="seller-contact-card__phone-icon">
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>
                                    </svg>
                                </span>
                                <span class="seller-contact-card__phone-num"
                                      id="js-seller-phone"
                                      data-full-phone="{{ $sellerPhoneRaw }}">
                                    {{ $sellerPhoneMasked }}
                                </span>
                            </div>

                            @if ($sellerPhoneRaw)
                                <button type="button"
                                        class="seller-contact-card__btn-show"
                                        id="js-show-phone-btn">
                                    показать
                                </button>
                            @endif
                        </div>
                    </div>
                </section>

                {{-- 3. ОТЗЫВЫ ОБ ОБЪЕКТЕ + ФОРМА ДОБАВЛЕНИЯ (из checkzimmer) --}}
                <section class="advert-card advert-reviews" id="reviews-section">
                    <div class="advert-reviews__header">
                        <div class="advert-reviews__title-wrap">
                            <h2 class="advert-section-title" style="margin-bottom: 0;">Отзывы</h2>
                            @if ($averageRating)
                                <span class="advert-reviews__score-badge">
                                    ★ {{ number_format((float) $averageRating, 1) }}
                                    <small>({{ $reviewsCount }})</small>
                                </span>
                            @endif
                        </div>

                        <button type="button"
                                class="advert-reviews__toggle-btn"
                                id="js-toggle-review-form">
                            Написать отзыв
                        </button>
                    </div>

                    {{-- Форма добавления нового отзыва --}}
                    <div class="advert-review-form-wrap" id="js-review-form-wrap" hidden>
                        <form action="{{ $reviewActionUrl }}" method="POST" class="advert-form" id="js-review-form">
                            @csrf
                            <input type="hidden" name="listing_id" value="{{ $listing->id }}">

                            <div class="advert-form__row">
                                <label class="advert-form__label">Ваша оценка *</label>
                                <div class="advert-star-picker" id="js-star-picker" role="radiogroup" aria-label="Оценка от 1 до 5">
                                    <input type="hidden" name="rating" id="js-rating-input" value="5" required>
                                    @for ($star = 1; $star <= 5; $star++)
                                        <button type="button"
                                                class="advert-star-picker__btn is-active"
                                                data-value="{{ $star }}"
                                                aria-label="Оценка {{ $star }}">
                                            ★
                                        </button>
                                    @endfor
                                    <span class="advert-star-picker__hint" id="js-rating-label">Отлично (5/5)</span>
                                </div>
                            </div>

                            <div class="advert-form__grid advert-form__grid--2">
                                <div class="advert-form__group">
                                    <label class="advert-form__label" for="review-author-name">Ваше имя *</label>
                                    <input type="text"
                                           id="review-author-name"
                                           name="name"
                                           class="advert-form__input"
                                           value="{{ auth()->user()->name ?? '' }}"
                                           placeholder="Как к вам обращаться"
                                           required>
                                </div>

                                <div class="advert-form__group">
                                    <label class="advert-form__label" for="review-title">Заголовок отзыва *</label>
                                    <input type="text"
                                           id="review-title"
                                           name="title"
                                           class="advert-form__input"
                                           placeholder="Например: Чистая квартира, удобное расположение"
                                           required>
                                </div>
                            </div>

                            <div class="advert-form__group">
                                <label class="advert-form__label" for="review-body">Комментарий *</label>
                                <textarea id="review-body"
                                          name="description"
                                          rows="4"
                                          class="advert-form__textarea"
                                          placeholder="Расскажите о впечатлениях от проживания и общения с владельцем"
                                          required></textarea>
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

                    {{-- Список опубликованных отзывов --}}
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
                        <p class="advert-muted" style="margin-top: 12px;">
                            Пока нет отзывов об этом объекте. Станьте первым, кто поделится впечатлением!
                        </p>
                    @endif
                </section>
            </div>

            {{-- Правая колонка (сайдбар) --}}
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

                    <button type="button"
                            class="advert-btn advert-btn--primary advert-btn--block"
                            style="margin-top: 14px;"
                            data-open-inquiry-modal>
                        Запросить бронирование
                    </button>
                </div>

                <div class="advert-card advert-seller">
                    <h3 class="advert-sidebar-title">Арендодатель</h3>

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

    {{-- МОДАЛЬНОЕ ОКНО ЗАЯВКИ НА АРЕНДУ (адаптация InquiryForm из checkzimmer) --}}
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
                        <input type="date"
                               id="inq-arrival"
                               name="arrival_date"
                               class="advert-form__input"
                               min="{{ date('Y-m-d') }}"
                               required>
                    </div>

                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-departure">Дата выезда *</label>
                        <input type="date"
                               id="inq-departure"
                               name="departure_date"
                               class="advert-form__input"
                               min="{{ date('Y-m-d', strtotime('+1 day')) }}"
                               required>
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
                        <input type="text"
                               id="inq-name"
                               name="name"
                               class="advert-form__input"
                               value="{{ auth()->user()->name ?? '' }}"
                               placeholder="Имя или название компании"
                               required>
                    </div>

                    <div class="advert-form__group">
                        <label class="advert-form__label" for="inq-phone">Телефон *</label>
                        <input type="tel"
                               id="inq-phone"
                               name="phone"
                               class="advert-form__input"
                               value="{{ auth()->user()->phone ?? '' }}"
                               placeholder="+7 (___) ___-__-__"
                               required>
                    </div>
                </div>

                <div class="advert-form__group">
                    <label class="advert-form__label" for="inq-email">Email (для подтверждения)</label>
                    <input type="email"
                           id="inq-email"
                           name="email"
                           class="advert-form__input"
                           value="{{ auth()->user()->email ?? '' }}"
                           placeholder="name@example.com">
                </div>

                <div class="advert-form__group">
                    <label class="advert-form__label" for="inq-message">Комментарий к заявке</label>
                    <textarea id="inq-message"
                              name="message"
                              rows="3"
                              class="advert-form__textarea"
                              placeholder="Укажите пожелания по заселению, времени приезда или дополнительные вопросы"></textarea>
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

    {{-- СТИЛИ ДЛЯ НОВЫХ БЛОКОВ (можно перенести в общий CSS-файл модуля) --}}
    <style>
        /* Бейджи в описании */
        .advert-section-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .advert-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        .advert-badge {
            display: inline-flex;
            align-items: center;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 500;
            line-height: 1.3;
        }
        .advert-badge--gold { background: #FFF8E1; color: #9A6700; border: 1px solid #FFE082; }
        .advert-badge--green { background: #E8F5E9; color: #2E7D32; border: 1px solid #C8E6C9; }
        .advert-badge--neutral { background: #F1F5F9; color: #475569; }

        /* Удобства по категориям */
        .advert-facilities {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 20px;
            margin-top: 14px;
        }
        .advert-facilities__cat-title {
            font-size: 14px;
            font-weight: 600;
            color: #334155;
            margin: 0 0 10px;
            padding-bottom: 6px;
            border-bottom: 1px solid #E2E8F0;
        }
        .advert-facilities__list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .advert-facilities__item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            color: #1E293B;
        }
        .advert-facilities__icon,
        .advert-facilities__check {
            width: 16px;
            height: 16px;
            flex-shrink: 0;
            object-fit: contain;
        }

        /* Дополнения к карточке арендодателя */
        .seller-contact-card__langs {
            margin-top: 6px;
            font-size: 13px;
            color: #475569;
        }
        .seller-contact-card__btns-group {
            display: flex;
            gap: 10px;
            width: 100%;
        }
        .seller-contact-card__btn-msg,
        .seller-contact-card__btn-inquiry {
            flex: 1;
            height: 42px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: background-color 0.2s, border-color 0.2s;
        }
        .seller-contact-card__btn-inquiry {
            background: #2E7D32;
            color: #FFFFFF;
            border: 1px solid #2E7D32;
        }
        .seller-contact-card__btn-inquiry:hover {
            background: #256628;
        }

        /* Рейтинг в шапке */
        .advert-meta__rating {
            color: #D97706;
            font-weight: 600;
        }
        .advert-meta__rating-count {
            color: #64748B;
            font-weight: 400;
        }

        /* Отзывы */
        .advert-reviews__header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
        }
        .advert-reviews__title-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .advert-reviews__score-badge {
            background: #FFFBEB;
            color: #B45309;
            border: 1px solid #FDE68A;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 14px;
            font-weight: 600;
        }
        .advert-reviews__toggle-btn {
            padding: 8px 16px;
            border-radius: 8px;
            border: 1px solid #CBD5E1;
            background: #FFFFFF;
            color: #1E293B;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
        }
        .advert-reviews__toggle-btn:hover {
            background: #F8FAFC;
        }
        .advert-review-form-wrap {
            margin-top: 16px;
            padding: 18px;
            background: #F8FAFC;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
        }
        .advert-reviews__list {
            display: flex;
            flex-direction: column;
            gap: 14px;
            margin-top: 18px;
        }
        .advert-review-item {
            padding: 16px;
            border: 1px solid #E2E8F0;
            border-radius: 10px;
            background: #FFFFFF;
        }
        .advert-review-item__top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 8px;
        }
        .advert-review-item__author {
            font-weight: 600;
            font-size: 15px;
            color: #0F172A;
        }
        .advert-review-item__title {
            font-size: 14px;
            font-weight: 500;
            color: #334155;
            margin-top: 2px;
        }
        .advert-review-item__meta {
            text-align: right;
            flex-shrink: 0;
        }
        .advert-review-item__stars {
            color: #CBD5E1;
            font-size: 15px;
            letter-spacing: 1px;
        }
        .advert-review-item__stars .is-filled {
            color: #F59E0B;
        }
        .advert-review-item__date {
            display: block;
            font-size: 12px;
            color: #64748B;
            margin-top: 2px;
        }
        .advert-review-item__text {
            margin: 0;
            font-size: 14px;
            line-height: 1.55;
            color: #334155;
        }

        /* Выбор звёзд */
        .advert-star-picker {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        .advert-star-picker__btn {
            background: none;
            border: none;
            padding: 0 2px;
            font-size: 26px;
            line-height: 1;
            color: #CBD5E1;
            cursor: pointer;
            transition: transform 0.1s, color 0.1s;
        }
        .advert-star-picker__btn.is-active,
        .advert-star-picker__btn.is-hovered {
            color: #F59E0B;
        }
        .advert-star-picker__btn:hover {
            transform: scale(1.12);
        }
        .advert-star-picker__hint {
            margin-left: 10px;
            font-size: 13px;
            color: #475569;
        }

        /* Общие элементы форм и кнопок */
        .advert-form__grid {
            display: grid;
            gap: 14px;
        }
        .advert-form__grid--2 { grid-template-columns: repeat(2, 1fr); }
        .advert-form__grid--3 { grid-template-columns: repeat(3, 1fr); }
        .advert-form__group {
            display: flex;
            flex-direction: column;
            gap: 6px;
            margin-bottom: 14px;
        }
        .advert-form__row {
            margin-bottom: 14px;
        }
        .advert-form__label {
            font-size: 13px;
            font-weight: 500;
            color: #334155;
        }
        .advert-form__input,
        .advert-form__textarea {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #CBD5E1;
            border-radius: 8px;
            font-size: 14px;
            color: #0F172A;
            background: #FFFFFF;
            box-sizing: border-box;
        }
        .advert-form__input:focus,
        .advert-form__textarea:focus {
            outline: none;
            border-color: #2E7D32;
            box-shadow: 0 0 0 3px rgba(46, 125, 50, 0.12);
        }
        .advert-form__checkbox {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #475569;
            margin-bottom: 14px;
            cursor: pointer;
        }
        .advert-form__actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        .advert-form__status {
            padding: 10px 12px;
            border-radius: 8px;
            font-size: 13px;
            margin-bottom: 12px;
        }
        .advert-form__status.is-success {
            background: #E8F5E9;
            color: #1B5E20;
            border: 1px solid #A5D6A7;
        }
        .advert-form__status.is-error {
            background: #FEF2F2;
            color: #991B1B;
            border: 1px solid #FECACA;
        }
        .advert-btn {
            padding: 10px 18px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            border: 1px solid transparent;
            text-align: center;
        }
        .advert-btn--primary {
            background: #2E7D32;
            color: #FFFFFF;
        }
        .advert-btn--primary:hover {
            background: #256628;
        }
        .advert-btn--ghost {
            background: #FFFFFF;
            border-color: #CBD5E1;
            color: #334155;
        }
        .advert-btn--block {
            width: 100%;
            display: block;
        }

        /* Модальное окно заявки */
        .advert-modal {
            position: fixed;
            inset: 0;
            z-index: 1050;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .advert-modal[hidden] {
            display: none;
        }
        .advert-modal__backdrop {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
        }
        .advert-modal__dialog {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 560px;
            max-height: 90vh;
            overflow-y: auto;
            background: #FFFFFF;
            border-radius: 14px;
            padding: 24px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
        }
        .advert-modal__header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            margin-bottom: 18px;
        }
        .advert-modal__title {
            margin: 0;
            font-size: 20px;
            font-weight: 700;
            color: #0F172A;
        }
        .advert-modal__subtitle {
            margin: 4px 0 0;
            font-size: 13px;
            color: #64748B;
        }
        .advert-modal__close {
            background: none;
            border: none;
            font-size: 26px;
            line-height: 1;
            color: #64748B;
            cursor: pointer;
        }

        @media (max-width: 640px) {
            .advert-form__grid--2,
            .advert-form__grid--3 {
                grid-template-columns: 1fr;
            }
            .seller-contact-card__btns-group {
                flex-direction: column;
            }
        }
    </style>

    {{-- СКРИПТЫ: показ телефона, модалка заявки, звёздный рейтинг и отправка форм --}}
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            // 1. Показ телефона продавца
            const showPhoneBtn = document.getElementById('js-show-phone-btn');
            const phoneTextEl = document.getElementById('js-seller-phone');
            if (showPhoneBtn && phoneTextEl) {
                showPhoneBtn.addEventListener('click', function () {
                    const fullPhone = phoneTextEl.getAttribute('data-full-phone');
                    if (fullPhone) {
                        phoneTextEl.innerHTML = '<a href="tel:' + fullPhone.replace(/[^+\d]/g, '') + '">' + fullPhone + '</a>';
                        showPhoneBtn.remove();
                    }
                });
            }

            // 2. Модальное окно заявки на аренду
            const inquiryModal = document.getElementById('js-inquiry-modal');
            const openModalBtns = document.querySelectorAll('[data-open-inquiry-modal]');
            const closeModalBtns = document.querySelectorAll('[data-close-inquiry-modal]');

            function openInquiryModal() {
                if (!inquiryModal) return;
                inquiryModal.hidden = false;
                document.body.style.overflow = 'hidden';
            }

            function closeInquiryModal() {
                if (!inquiryModal) return;
                inquiryModal.hidden = true;
                document.body.style.overflow = '';
            }

            openModalBtns.forEach(btn => btn.addEventListener('click', openInquiryModal));
            closeModalBtns.forEach(btn => btn.addEventListener('click', closeInquiryModal));
            document.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && inquiryModal && !inquiryModal.hidden) {
                    closeInquiryModal();
                }
            });

            // 3. Раскрытие формы отзыва и выбор звёзд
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

            // 4. AJAX-отправка форм (заявка и отзыв)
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