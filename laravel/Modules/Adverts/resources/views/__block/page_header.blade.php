<nav class="breadcrumbs" aria-label="Хлебные крошки">
    <ol class="breadcrumbs__list">
        <li class="breadcrumbs__item">
            <a href="{{ url('/') }}" class="breadcrumbs__link">Главная</a>
        </li>

        @if (!empty($ar_bread) && is_array($ar_bread))
            @foreach ($ar_bread as $k => $v)
                @if ($loop->last)
                    <li class="breadcrumbs__item breadcrumbs__item--active">{{ $v }}</li>
                @else
                    <li class="breadcrumbs__item">
                        <a href="{{ $k }}" class="breadcrumbs__link">{{ $v }}</a>
                    </li>
                @endif
            @endforeach
        @endif
    </ol>
</nav>