@extends('admin::layouts.master')
@section('title', $title)
@section('css_block')
@parent
<link rel="stylesheet" href="/lib/tom-select/bootstrap5.min.css">

@vite(['Modules/Admin/resources/assets/sass/tom_select.scss'])
@endsection