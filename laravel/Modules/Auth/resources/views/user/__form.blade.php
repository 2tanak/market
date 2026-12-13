<div class="admin-form">
  
   @include('admin::components.select',
	[
	'title'           => 'roles[]',
	'label'           => __('auth::form.user.roles'),
	'value'           =>  $model->getRoleNames()->toArray(),
	'id'              => 'roles-select',
	'placeholder'     => __('auth::form.user.roles_placeholder'),
	'multiple'        => 'multiple',
	'option'      => \Modules\Auth\Model\Role\Model::getRolesAr() 
	])

   @include('admin::components.input',
	[
	'title'=>'email',
	'label'=>__('auth::form.user.email'),
	'value'=>$model->email
	])
	
   @include('admin::components.input',
	[
	'title'=>'first_name',
	'label'=>__('auth::form.user.first_name'),
	'value'=>$model->first_name
	])
	
	@include('admin::components.input',
	[
	'title'=>'last_name',
	'label'=>__('auth::form.user.last_name'),
	'value'=>$model->last_name 
	])
 	 
	@include('admin::components.input',
	['title'     => 'phone',
	'label'      => __('auth::form.user.phone'),
	'value'      =>  $model->phone,
	'maxlength'  => 18,
	'placeholder' => "+7 (___) ___-__-__",
	'class' => "phone",
	])
	
	@include('admin::components.select',
	[
	'title'  => 'blocked',
	'label'  => __('auth::form.user.blocked'),
	'value'  => $model->blocked ?? 1,
	'option' => array_combine([0, 1], [__('auth::form.user.status_blocked'), __('auth::form.user.status_active')])
	])
	
	@include('admin::components.input',
	[
	'title' => 'password',
	'label' => __('auth::form.user.password'),
	'value'  => $model->password,
	'clear'  => ''
	])
	
	@include('admin::components.input',
	[
	'title' => 'password_confirmation',
	'label' => __('auth::form.user.password_confirmation'),
	'value'  => $model->confirmed,
	'clear'  => ''
	])
	

</div>

@section('js_block')
@parent
@endsection