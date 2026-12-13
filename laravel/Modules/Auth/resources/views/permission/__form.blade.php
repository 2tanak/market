<div class="admin-form">

	@include('admin::components.select',
	[
	'title' => 'roles[]',
	'label' => __('auth::form.permission.roles'),
	'value' => $model->getRoleNames()->toArray(),
	'id' => 'roles-select',
	'placeholder' => __('auth::form.permission.roles_placeholder'),
	'multiple' => 'multiple',
	'option' => \Modules\Auth\Model\Role\Model::getRolesAr()
	])


	@include('admin::components.input',
	[
	'title'=>'name',
	'label'=>__('auth::form.permission.name'),
	'value'=>$model->name
	])
	@include('admin::components.input',
	[
	'title'=>'slug',
	'label'=>__('auth::form.permission.slug'),
	'value'=>$model->slug,
	'maxlength'  => 255,
	])

</div>

@section('js_block')
@parent
@endsection