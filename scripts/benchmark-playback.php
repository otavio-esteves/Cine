<?php

use App\Catalog\Catalog;
use App\Vod\Playback;
use Database\Seeders\AuditCatalogSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('testing') || config('database.connections.pgsql.host') !== 'db-test'
    || DB::connection()->getDatabaseName() !== 'cine_test') {
    fwrite(STDERR, "Execute no serviço php-test e no PostgreSQL descartável db-test.\n");
    exit(1);
}

$implementations = ['atual' => [app(Playback::class), 'publicVersion']];
if (isset($argv[1])) {
    $baseline = require $argv[1];
    if (! is_callable($baseline)) {
        throw new RuntimeException('O arquivo de referência deve retornar uma função de autorização.');
    }
    $implementations = ['referência' => $baseline] + $implementations;
}

DB::beginTransaction();
try {
    (new AuditCatalogSeeder)->run();
    DB::statement(<<<'SQL'
        INSERT INTO titles (id, slug, name, search_name, type, year, published_at)
        SELECT gen_random_uuid(), 'benchmark-' || n, 'Obra sintética ' || n, 'obra sintetica ' || n,
            'film', 2026, CASE WHEN n % 2 = 0 THEN CURRENT_TIMESTAMP END
        FROM generate_series(1, 2500) AS n
        SQL);
    DB::statement(<<<'SQL'
        INSERT INTO media_versions (id, title_id, kind, provider, source_ref, state)
        SELECT gen_random_uuid(), titles.id, kind, 'audit', 'benchmark', 'ready'
        FROM titles CROSS JOIN (VALUES ('video'), ('art')) AS kinds(kind)
        WHERE slug LIKE 'benchmark-%'
        SQL);
    DB::statement(<<<'SQL'
        INSERT INTO art_contents (version_id, mime_type, encoded)
        SELECT media_versions.id, fixture.mime_type, fixture.encoded
        FROM media_versions CROSS JOIN art_contents AS fixture
        WHERE media_versions.source_ref = 'benchmark' AND kind = 'art' AND fixture.version_id = ?
        SQL, [AuditCatalogSeeder::ART]);
    DB::statement(<<<'SQL'
        UPDATE titles SET active_art_id = art.id, active_video_id = video.id
        FROM media_versions AS art JOIN media_versions AS video
            ON video.title_id = art.title_id AND video.kind = 'video'
        WHERE titles.id = art.title_id AND art.kind = 'art' AND titles.slug LIKE 'benchmark-%'
        SQL);
    DB::statement('ANALYZE titles, media_versions, art_contents, seasons, episodes');

    $catalog = app(Catalog::class);
    foreach (['filme' => AuditCatalogSeeder::VIDEO, 'episódio' => AuditCatalogSeeder::EPISODE_VIDEO] as $kind => $version) {
        $times = [];
        for ($iteration = -20; $iteration < 200; $iteration++) {
            $order = $iteration % 2 === 0 ? $implementations : array_reverse($implementations, true);
            foreach ($order as $label => $authorize) {
                $start = hrtime(true);
                $authorize($version, $catalog);
                if ($iteration >= 0) {
                    $times[$label][] = (hrtime(true) - $start) / 1e6;
                }
            }
        }

        foreach ($implementations as $label => $authorize) {
            DB::enableQueryLog();
            DB::flushQueryLog();
            if ($authorize($version, $catalog)?->id !== $version) {
                throw new RuntimeException('A versão sintética precisa estar visível.');
            }
            $queries = DB::getQueryLog();
            DB::disableQueryLog();
            DB::flushQueryLog();
            $durations = $times[$label];
            sort($durations);
            printf("%s %s | %d consultas | %d amostras | p50 %.3f ms | p95 %.3f ms\n",
                $label, $kind, count($queries), count($durations), $durations[99], $durations[189]);
            foreach ($queries as $query) {
                foreach (DB::select('EXPLAIN (ANALYZE, BUFFERS, COSTS OFF) '.$query['query'], $query['bindings']) as $line) {
                    echo $line->{'QUERY PLAN'}, PHP_EOL;
                }
            }
        }
    }

} finally {
    DB::rollBack();
}
