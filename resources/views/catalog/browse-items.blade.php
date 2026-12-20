<ul @class(['result-grid', 'result-landscape' => $section === 'Curtas']) data-page-items
    data-page-index="{{ $titles->currentPage() }}" data-page-next="{{ $titles->nextPageUrl() }}">
    @foreach ($titles as $title)
        @include('catalog.card', ['poster' => $section !== 'Curtas'])
    @endforeach
</ul>
