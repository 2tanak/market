@extends('admin::layouts.master')

@section('title', $title)

@section('content')

<div class="table-container">
    <table class="custom-table">
        <thead>
            <tr>
                <th>@lang('adverts::table.categories.name')</th>
                <th>@lang('adverts::table.categories.slug')</th>
                <th>@lang('adverts::table.categories.parent')</th>
                <th>@lang('adverts::table.categories.date')</th>
                <th class="col-actions-header">
                    <a href="{{ route($route_path . '.create') }}" class="btn-add">@lang('admin::buttons.add')</a>
                </th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $i)
                <tr>
                    <td class="col-title">{{ Str::limit($i->name, 40, '...') }}</td>
                    <td>{{ $i->slug }}</td>
                    <td>{{ $i->parent?->name ?? '—' }}</td>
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
            @endforeach
        </tbody>
    </table>
</div>
<div class="pagination-wrapper">
    {{ $items->links('partials.custom-pagination') }}
</div>

@endsection
