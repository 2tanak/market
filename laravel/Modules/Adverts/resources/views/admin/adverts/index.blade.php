@extends('adverts::layouts.master')

@section('css_block')
    @parent
    @vite(['Modules/Adverts/resources/assets/sass/admin/adverts.scss'])
@endsection

@section('content')

<div id="app">
    <admin-adverts-filter
        :categories="{{ json_encode(\Modules\Adverts\Model\Listing\Model::getCategoriesList()) }}"
        :initial-category="{{ json_encode((string) request('ads_category_id', '')) }}"
        :initial-query="{{ json_encode((string) request('q', '')) }}"
        :action-url="{{ json_encode(route('adverts.index')) }}"
        :labels="{{ json_encode(__('adverts::filters')) }}"
    ></admin-adverts-filter>
</div>

<div id="adverts-list-container">
    <div class="table-container">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>@lang('adverts::table.adverts.title')</th>
                    <th>@lang('adverts::table.adverts.category')</th>
                    <th>@lang('adverts::table.adverts.price')</th>
                    <th>@lang('adverts::table.adverts.description')</th>
                    <th>@lang('adverts::table.adverts.date')</th>
                    <th class="col-actions-header">
                        <a href="{{ route('adverts.create') }}" class="btn-add">@lang('admin::buttons.add')</a>
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $i)
                    <tr>
                        <td class="col-title">{{ Str::limit($i->title, 40, '...') }}</td>
                        <td>{{ $i->category?->name ?? '—' }}</td>
                        <td style="white-space: nowrap;">{{ number_format((int) $i->price, 0, '.', ' ') }}</td>
                        <td class="col-description">
                            {{ Str::limit(strip_tags($i->description), 120, '...') }}
                        </td>
                        <td class="col-date">
                            <span class="date-badge">{{ $i->created_at?->format('d.m.Y') }}</span>
                        </td>
                        <td class="col-actions">
                            <div class="action-dropdown">
                                <button type="button" class="btn-action-trigger">
                                    <span></span>
                                    <span></span>
                                    <span></span>
                                </button>

                                <div class="action-menu">
                                    <a href="{{ route($route_path . '.edit', $i) }}" class="action-link">@lang('admin::buttons.edit')</a>
                                    <form method="POST" action="{{ route($route_path . '.destroy', $i) }}" onsubmit="return confirm('{{ __('admin::buttons.delete_confirm') }}')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="action-link delete-link" style="background:none;border:none;">@lang('admin::buttons.delete')</button>
                                    </form>
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; color: #64748b; padding: 20px;">
                            @lang('adverts::table.adverts.empty')
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-wrapper">
        {{ $items->links('partials.custom-pagination') }}
    </div>
</div>

@endsection
