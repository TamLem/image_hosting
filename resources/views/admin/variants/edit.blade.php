@extends('admin.layout', ['title' => 'Edit Variant'])

@section('content')
    <h1>Edit variant: <span class="mono">{{ $variant->name }}</span></h1>

    <div class="panel">
        <form method="post" action="{{ route('admin.variants.update', $variant) }}">
            @include('admin.variants._form', ['submitLabel' => 'Save variant', 'method' => 'PUT'])
        </form>
    </div>
@endsection
