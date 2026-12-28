@if ($errors->any())
    <div class="alert alert-danger" role="alert">
        @foreach (array_unique($errors->all()) as $error)
            <div>{{ $error }}</div>
        @endforeach
    </div>
@endif
