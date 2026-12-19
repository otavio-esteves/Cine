<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $categories = [
            'acao' => 'Ação', 'animacao' => 'Animação', 'aventura' => 'Aventura', 'biografia' => 'Biografia',
            'comedia' => 'Comédia', 'crime' => 'Crime', 'documentario' => 'Documentário', 'drama' => 'Drama',
            'familia' => 'Família', 'fantasia' => 'Fantasia', 'faroeste' => 'Faroeste', 'ficcao' => 'Ficção',
            'ficcao-cientifica' => 'Ficção científica', 'guerra' => 'Guerra', 'historia' => 'História',
            'misterio' => 'Mistério', 'musical' => 'Musical', 'romance' => 'Romance',
            'suspense' => 'Suspense', 'terror' => 'Terror',
        ];

        foreach ($categories as $slug => $name) {
            DB::table('categories')->insertOrIgnore(compact('slug', 'name'));
        }
    }

    public function down(): void
    {
        // Preserve categories that may already have been assigned to titles.
    }
};
