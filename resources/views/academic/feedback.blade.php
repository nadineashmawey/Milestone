@if(session('success'))<p class="academic-notice" role="status">{{ session('success') }}</p>@endif
@if($errors->any())
<div class="academic-error" role="alert"><strong>Please check the following:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@push('styles')
@vite('resources/css/academic-workflows.css')
@endpush
