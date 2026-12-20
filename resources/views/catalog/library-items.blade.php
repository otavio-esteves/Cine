@foreach ($titles as $title)
    @include('catalog.card', ['poster' => true])
@endforeach
