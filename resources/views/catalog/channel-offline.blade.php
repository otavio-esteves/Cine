@extends('layouts.catalog')

@section('title', 'Cinne TV')

@section('content')
    <section class="catalog browse-page" aria-labelledby="page-heading">
        <h1 id="page-heading">Cinne TV</h1>
        <div class="empty">
            <p>A programação está indisponível no momento.</p>
            <a class="btn" href="{{ route('catalog.browse') }}">Explorar catálogo</a>
        </div>
    </section>
@endsection
