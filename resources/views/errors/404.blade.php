@extends('layouts.catalog')
@section('title', 'Página indisponível')
@section('content')
    <div class="catalog browse-page">
        <div class="browse"><h1>Esta página está indisponível</h1></div>
        <a class="btn" href="{{ route('catalog.home') }}"><x-icon name="arrow" /> Voltar ao catálogo</a>
    </div>
@endsection
