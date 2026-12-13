@extends('admin::layouts.master')

@section('title', $title)

@section('css_block')
    @parent
    @vite(['Modules/Auth/resources/assets/sass/app.scss'])
@endsection

@section('js_block')
    @parent
    @vite(['Modules/Auth/resources/assets/js/app.js'])
@endsection

@section('content')

<div id="app">
    <admin-users-filter
        :initial-id="{{ json_encode((string) request('id', '')) }}"
        :initial-query="{{ json_encode((string) request('q', '')) }}"
        :action-url="{{ json_encode(route($route_path . '.index')) }}"
        :labels="{{ json_encode(__('auth::filters')) }}"
    ></admin-users-filter>
</div>

<div id="users-list-container">
    <div class="table-container">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>@lang('auth::table.user.id')</th>
                    <th>@lang('auth::table.user.name')</th>
                    <th>@lang('auth::table.user.email')</th>
                    <th>@lang('auth::table.user.date')</th>
                    <th class="col-actions-header">
                        <a href="{{ route($route_path . '.create') }}" class="btn-add">@lang('admin::buttons.add')</a>
                    </th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $i)
                    <tr>
                        <td>{{ $i->id }}</td>
                        <td class="col-title">{{ $i->first_name }}</td>
                        <td class="col-description">
                            {{ $i->email }}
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
                        <td colspan="5" style="text-align: center; color: #64748b; padding: 20px;">
                            @lang('auth::table.user.empty')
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
