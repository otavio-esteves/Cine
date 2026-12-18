@extends('layouts.catalog')

@section('title', 'Fontes e licenças')

@section('content')
    <div class="catalog license-page">
        <header class="browse"><h1 id="page-heading" tabindex="-1">Fontes e licenças</h1></header>
        <details><summary>Inter</summary><pre>{{ file_get_contents(resource_path('fonts/inter-OFL.txt')) }}</pre></details>
        <details><summary>Barlow Condensed</summary><pre>{{ file_get_contents(resource_path('fonts/barlowcondensed-OFL.txt')) }}</pre></details>
        <details><summary>Bricolage Grotesque</summary><pre>{{ file_get_contents(resource_path('fonts/bricolage-grotesque-OFL.txt')) }}</pre></details>
    </div>
@endsection
