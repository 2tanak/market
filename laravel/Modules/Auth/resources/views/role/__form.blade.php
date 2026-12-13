<div class="admin-form">

   

   @include('admin::components.input',
	[
	'title'=>'name',
	'label'=>__('auth::form.role.name'),
	'value'=>$model->name
	])
	@include('admin::components.input',
	[
	'title'=>'slug',
	'label'=>__('auth::form.role.slug'),
	'value'=>$model->slug
	])

</div>

@section('js_block')
@parent
@endsection