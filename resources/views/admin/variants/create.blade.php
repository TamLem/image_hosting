@extends('admin.layout', ['title' => 'Create Variant'])

@section('content')
    <h1>Create variant</h1>

    <div class="panel">
        <form method="post" action="{{ route('admin.variants.store') }}">
            @include('admin.variants._form', ['submitLabel' => 'Create variant'])
        </form>
    </div>
@endsection
