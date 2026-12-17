<?php

namespace Database\Seeders;

use App\Catalog\Catalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class AuditCatalogSeeder extends Seeder
{
    public const FILM = '10000000-0000-4000-8000-000000000001';

    public const SERIES = '10000000-0000-4000-8000-000000000002';

    public const EPISODE = '10000000-0000-4000-8000-000000000003';

    public const VIDEO = '10000000-0000-4000-8000-000000000004';

    public const ART = '10000000-0000-4000-8000-000000000005';

    public const SERIES_ART = '10000000-0000-4000-8000-000000000006';

    public const EPISODE_VIDEO = '10000000-0000-4000-8000-000000000007';

    private const PLACEHOLDER_SYNOPSIS = 'Uma história original criada para testar o Cine.';

    public function run(): void
    {
        abort_unless(app()->environment('testing') || (app()->environment('local') && config('cine.audit_catalog')), 403);
        $cover = file_get_contents(base_path('cine-fixtures/catalog-cover.png'));
        abort_if($cover === false, 500);

        DB::transaction(function () use ($cover): void {
            foreach ([
                [self::FILM, 'fixture-estacao', 'estacao-das-orquideas', 'Estação das Orquídeas', 'film', 'ficcao', 'Ficção'],
                [self::SERIES, 'fixture-relogio', 'relogio-de-papel', 'Relógio de Papel', 'series', 'drama', 'Drama'],
            ] as $rank => [$id, $legacy, $slug, $name, $type, $category, $label]) {
                DB::table('titles')->insertOrIgnore([
                    'id' => $id, 'legacy_id' => $legacy, 'slug' => $slug, 'name' => $name, 'search_name' => Catalog::normalize($name),
                    'type' => $type, 'year' => 2026, 'synopsis' => self::PLACEHOLDER_SYNOPSIS,
                    'credits' => json_encode([['name' => 'Autor <Exemplo>', 'role' => 'Roteiro', 'url' => 'javascript:invalid']], JSON_THROW_ON_ERROR),
                    'art_alt' => 'Faixas coloridas diagonais', 'art_approved' => true,
                    'duration_seconds' => $type === 'film' ? 30 : null,
                    'highlight_rank' => $rank + 1, 'published_at' => now(),
                ]);
                DB::table('categories')->insertOrIgnore(['slug' => $category, 'name' => $label]);
                DB::table('category_title')->insertOrIgnore([
                    'category_id' => DB::table('categories')->where('slug', $category)->value('id'),
                    'title_id' => $id,
                ]);
            }
            DB::table('seasons')->insertOrIgnore(['title_id' => self::SERIES, 'number' => 1, 'published_at' => now()]);
            DB::table('episodes')->insertOrIgnore([
                'id' => self::EPISODE, 'season_id' => DB::table('seasons')->where('title_id', self::SERIES)->where('number', 1)->value('id'),
                'number' => 1, 'name' => 'O Primeiro Ponteiro', 'duration_seconds' => 30, 'published_at' => now(),
            ]);
            foreach ([
                [self::ART, self::FILM, null, 'art'], [self::SERIES_ART, self::SERIES, null, 'art'],
                [self::VIDEO, self::FILM, null, 'video'], [self::EPISODE_VIDEO, null, self::EPISODE, 'video'],
            ] as [$id, $title, $episode, $kind]) {
                DB::table('media_versions')->insertOrIgnore([
                    'id' => $id, 'title_id' => $title, 'episode_id' => $episode, 'kind' => $kind, 'provider' => 'audit',
                    'source_ref' => $kind === 'art' ? 'Arte sintética local' : 'audit-hls',
                    'state' => 'ready', 'rights_state' => 'approved', 'rights_ref' => 'Exemplo sintético local', 'withdrawal_limit_seconds' => 30,
                ]);
                if ($kind === 'art') {
                    DB::table('art_contents')->insertOrIgnore(['version_id' => $id, 'mime_type' => 'image/png', 'encoded' => base64_encode($cover)]);
                } else {
                    $caption = "WEBVTT\n\n00:00:00.000 --> 00:00:03.000\n[Som sintético]\n";
                    DB::table('caption_tracks')->insertOrIgnore([
                        'version_id' => $id, 'content' => $caption, 'sha256' => hash('sha256', $caption),
                        'source_ref' => 'Legenda sintética local', 'reviewed_at' => now(), 'rights_ref' => 'Exemplo sintético local',
                    ]);
                }
            }
            DB::table('titles')->where('id', self::FILM)->whereNull('active_art_id')->update(['active_art_id' => self::ART, 'active_video_id' => self::VIDEO]);
            DB::table('titles')->where('id', self::SERIES)->whereNull('active_art_id')->update(['active_art_id' => self::SERIES_ART]);
            DB::table('episodes')->where('id', self::EPISODE)->whereNull('active_video_id')->update(['active_video_id' => self::EPISODE_VIDEO]);

            if (app()->environment('local')) {
                $this->demoArt(self::FILM, self::ART, '10000000-0000-4000-8000-000000000105', 'estacao-das-orquideas',
                    'Uma estação ferroviária tomada por orquídeas à luz do entardecer.',
                    'Uma jovem botânica atravessa uma estação abandonada onde as orquídeas florescem fora de época. Entre os trilhos, ela encontra a primeira pista sobre um trem que nunca chegou ao destino.');
                $this->demoArt(self::SERIES, self::SERIES_ART, '10000000-0000-4000-8000-000000000106', 'relogio-de-papel',
                    'Relógios de latão e de papel numa oficina iluminada por um abajur.',
                    'Ao reabrir a relojoaria da família, uma restauradora encontra relógios dobrados em papel. Cada peça guarda uma hora que alguém preferiu esquecer.');
            }
        });
    }

    private function demoArt(string $title, string $previous, string $version, string $slug, string $alt, string $synopsis): void
    {
        $path = base_path("cine-fixtures/demo-art/$slug.webp");
        if (! is_file($path)) {
            return;
        }
        $art = file_get_contents($path);
        abort_if($art === false, 500);

        DB::table('media_versions')->insertOrIgnore([
            'id' => $version, 'title_id' => $title, 'kind' => 'art', 'provider' => 'audit', 'source_ref' => "Imagem sintética: $slug",
            'sha256' => hash('sha256', $art), 'state' => 'ready', 'rights_state' => 'approved',
            'rights_ref' => 'Capa gerada para a demonstração local', 'withdrawal_limit_seconds' => 30,
        ]);
        DB::table('art_contents')->insertOrIgnore(['version_id' => $version, 'mime_type' => 'image/webp', 'encoded' => base64_encode($art)]);
        DB::table('titles')->where('id', $title)->where('active_art_id', $previous)->whereNull('withdrawn_at')
            ->whereExists(DB::table('media_versions')->selectRaw('1')->where('id', $previous)->where('rights_state', 'approved'))
            ->update(['active_art_id' => $version, 'art_alt' => $alt]);
        DB::table('titles')->where('id', $title)->where('active_art_id', $version)->where('synopsis', self::PLACEHOLDER_SYNOPSIS)
            ->update(['synopsis' => $synopsis]);
    }
}
