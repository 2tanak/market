@extends('adverts::layouts.public')

@section('css_block')
    @parent
    @vite([
        'Modules/Adverts/resources/assets/sass/public/category-list.scss',
        'Modules/Adverts/resources/assets/sass/public/category-slider.scss',
    ])
@endsection

@section('content')
    <div class="catalog-header">
        <div class="catalog-title-wrap">
            <h1 class="category-title">{{ $category->name }}</h1>
            <span class="category-count">{{ $items->total() }} объявлений</span>
        </div>

        <select class="catalog-sort" name="sort">
            <option value="newest">Сначала новые</option>
            <option value="price_asc">Сначала дешевле</option>
            <option value="price_desc">Сначала дороже</option>
        </select>
    </div>

    <div class="catalog-layout">
        {{-- Левый сайдбар: фильтры --}}
        <aside class="catalog-sidebar">
            <form method="GET" action="">
                <div class="filter-group">
                    <label class="filter-label">Цена, ₸</label>
                    <div class="filter-range">
                        <input type="number" name="price_from" placeholder="От" value="{{ request('price_from') }}">
                        <input type="number" name="price_to" placeholder="До" value="{{ request('price_to') }}">
                    </div>
                </div>

                {{-- Место под динамические атрибуты категории --}}

                <div class="filter-actions">
                    <button type="submit" class="btn-filter-apply">Показать</button>
                    <a href="{{ url()->current() }}" class="btn-filter-reset">Сбросить фильтры</a>
                </div>
            </form>
        </aside>

        {{-- Правая колонка: список объявлений --}}
        <div class="catalog-main">
            @if ($items->count())
                <ul class="listings-list">
                    @foreach ($items as $item)
                        @php
                            $avatar = $item->files->firstWhere('description', 'avatar');
                            $avatarUrl = $avatar
                                ? \Illuminate\Support\Facades\Storage::disk($avatar->disk ?: 'public')->url($avatar->large_path ?: $avatar->original_path)
                                : null;
                            $childrenWithSlides = $item->children->filter(
                                fn ($child) => $child->files->isNotEmpty()
                            );
                        @endphp
                        <li class="listing-item">
                            <div class="listing-media {{ $childrenWithSlides->isNotEmpty() ? 'listing-media--with-children' : '' }}">
                                <a href="{{ route('advert', $item) }}" class="listing-media__main">
                                    @if ($avatarUrl)
                                        <img src="{{ $avatarUrl }}" alt="{{ $item->title }}" loading="lazy">
                                    @else
                                        <span>Нет фото</span>
                                    @endif
                                </a>

                                @if ($childrenWithSlides->isNotEmpty())
                                    <div class="listing-mini-sliders">
                                        @foreach ($childrenWithSlides as $child)
                                            <div class="listing-mini-card">
                                                @if (!empty($child->title))
                                                    <div class="listing-mini-card__title" title="{{ $child->title }}">
                                                        {{ $child->title }}
                                                    </div>
                                                @endif

                                                <div class="swiper listing-mini-swiper js-child-mini-swiper">
                                                    <div class="swiper-wrapper">
                                                        @foreach ($child->files as $slide)
                                                            @php
                                                                $slideUrl = \Illuminate\Support\Facades\Storage::disk($slide->disk ?: 'public')
                                                                    ->url($slide->small_path ?: $slide->original_path);
                                                            @endphp
                                                            <div class="swiper-slide">
                                                                <img src="{{ $slideUrl }}" alt="{{ $child->title }}" loading="lazy">
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>

                                                @if ($child->files->count() > 1)
                                                    <button type="button" class="listing-mini-nav listing-mini-prev" aria-label="Предыдущее фото">&#8249;</button>
                                                    <button type="button" class="listing-mini-nav listing-mini-next" aria-label="Следующее фото">&#8250;</button>
                                                    <div class="listing-mini-pagination"></div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="listing-body">
                                <div class="listing-header">
                                    <a href="{{ route('advert', $item) }}" class="listing-title">{{ $item->title }}</a>
                                    <span class="listing-price">
                                        {{ number_format((int) $item->price, 0, '.', ' ') }} ₸
                                    </span>
                                </div>

                                @if (!empty($item->properties) && is_array($item->properties))
                                    <div class="listing-props">
                                        @foreach (array_slice($item->properties, 0, 4) as $val)
                                            @if (is_scalar($val) && $val !== '')
                                                <span class="listing-prop-tag">{{ $val }}</span>
                                            @endif
                                        @endforeach
                                    </div>
                                @endif

                                @if (!empty($item->description))
                                    <p class="listing-description">
                                        {{ strip_tags($item->description) }}
                                    </p>
                                @endif

                                <div class="listing-footer">
                                    <span>{{ $item->properties['city'] ?? 'Казахстан' }}</span>
                                    <span>{{ $item->created_at?->format('d.m.Y') }}</span>
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="empty-state">
                    В этой категории пока нет объявлений.
                </div>
            @endif

            <div class="pagination-wrapper">
                {{ $items->links('partials.custom-pagination') }}
            </div>
        </div>
    </div>
@endsection

@section('js_block')
    @parent
    @vite(['Modules/Adverts/resources/assets/js/public/category-slider.js'])
@endsection