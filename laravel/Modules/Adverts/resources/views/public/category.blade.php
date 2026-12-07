@extends('adverts::layouts.public')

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
                        <li class="listing-item">
                            <a href="{{ route('advert', $item) }}" class="listing-thumb">
                                {{-- Когда появятся фото, заменишь на <img src="..." alt=""> --}}
                                <span>Нет фото</span>
                            </a>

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