<div class="admin-form">

@include('admin::components.image',['model'=>$model])

@include('admin::components.input',
	['title' => 'title',
	'label' => __('blog::form.title'),
	'value'  =>  $model->title,
	'placeholder' => __('blog::form.title_placeholder'),
	
	])


 
    <!-- Поле Description -->
   @include('admin::components.editor',
	[
	'title' => 'description',
	'label' => __('blog::form.description'),
	'value' => $model->description,
	'id'   => 'editor'
	])
	
@include('admin::components.slider',['model'=>$model])

</div>

@section('js_block')
    @parent
@endsection
