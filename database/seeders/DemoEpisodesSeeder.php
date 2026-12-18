<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class DemoEpisodesSeeder extends Seeder
{
    private const EPISODES = [
        1 => [
            2 => ['Minutos Dobráveis', 'Lia abre um relógio de papel e descobre um encontro que seu avô marcou e nunca conseguiu cumprir.'],
            3 => ['A Hora do Silêncio', 'Às três da tarde, a rua inteira perde o som. Lia só tem até o próximo toque do sino para entender o que aconteceu.'],
            4 => ['O Relógio da Praça', 'O relógio da praça começa a andar para trás, e um vizinho reconhece nos ponteiros a hora em que deixou a cidade.'],
        ],
        2 => [
            1 => ['A Cidade Sem Domingo', 'Uma cliente traz à oficina um calendário que pula todos os domingos. Lia aceita consertá-lo antes do fim de semana.'],
            2 => ['O Último Compasso', 'Uma partitura escondida na caixa de um relógio leva Lia ao teatro onde sua mãe ensaiava.'],
            3 => ['Quando os Ponteiros Param', 'Com a oficina prestes a fechar, Lia reúne os relógios restaurados e finalmente descobre por que o avô os guardava.'],
        ],
    ];

    public function run(): void
    {
        abort_unless(app()->environment('local') && config('cine.audit_catalog'), 403);
        $titleId = AuditCatalogSeeder::SERIES;
        $publishedAt = now();

        DB::transaction(function () use ($titleId, $publishedAt): void {
            $title = DB::table('titles')->where('id', $titleId)->where('slug', 'relogio-de-papel')->lockForUpdate()->first();
            abort_if($title === null, 404, 'A série de demonstração Relógio de Papel precisa estar no catálogo local.');

            foreach (self::EPISODES as $season => $episodes) {
                $seasonKey = ['title_id' => $titleId, 'number' => $season];
                DB::table('seasons')->insertOrIgnore($seasonKey + ['published_at' => $publishedAt]);
                $seasonId = DB::table('seasons')->where($seasonKey)->value('id');

                foreach ($episodes as $number => [$name, $synopsis]) {
                    $suffix = sprintf('%06d%06d', $season, $number);
                    $episodeId = '20000000-0000-4000-8000-'.$suffix;
                    $videoId = '20000000-0000-4000-8001-'.$suffix;
                    $inserted = DB::table('episodes')->insertOrIgnore([
                        'id' => $episodeId, 'season_id' => $seasonId, 'number' => $number,
                        'name' => $name, 'synopsis' => $synopsis, 'duration_seconds' => 8, 'published_at' => $publishedAt,
                    ]);
                    if ($inserted === 0) {
                        continue;
                    }

                    DB::table('media_versions')->insert([
                        'id' => $videoId, 'episode_id' => $episodeId, 'kind' => 'video', 'provider' => 'audit',
                        'source_ref' => 'audit-hls', 'state' => 'ready',
                    ]);
                    DB::table('episodes')->where('id', $episodeId)->update(['active_video_id' => $videoId]);
                }
            }
        });
    }
}
