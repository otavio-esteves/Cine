<?php

namespace App\Editorial;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Throwable;

final class TmdbClient
{
    public function __construct(private readonly string $token) {}

    /** @return array<string, mixed> */
    public function get(string $path, array $query = [], bool $allowMissing = false): array
    {
        $response = $this->request()->acceptJson()->withToken($this->token)
            ->get('https://api.themoviedb.org/3/'.$path, $query + ['language' => 'pt-BR']);

        if ($allowMissing && $response->notFound()) {
            return [];
        }
        if (! $response->successful()) {
            throw new RuntimeException(match ($response->status()) {
                401, 403 => 'O TMDB recusou o token de leitura.',
                429 => 'O TMDB limitou temporariamente as consultas. Execute a importação novamente mais tarde.',
                default => "A consulta ao TMDB ({$path}) retornou HTTP {$response->status()}.",
            });
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException("O TMDB retornou dados inválidos para {$path}.");
        }

        return $data;
    }

    /** @param list<int> $numbers */
    public function seasonEpisodes(int $series, array $numbers, bool $allowMissing = false): iterable
    {
        foreach (array_chunk($numbers, 8) as $batch) {
            $paths = array_map(static fn (int $number): string => "season/{$number}", $batch);
            $details = count($paths) > 1
                ? $this->get("tv/{$series}", ['append_to_response' => implode(',', $paths)], $allowMissing)
                : [];
            foreach ($batch as $index => $number) {
                $path = $paths[$index];
                yield $number => $details[$path]['episodes'] ?? $this->get("tv/{$series}/{$path}", allowMissing: $allowMissing)['episodes'] ?? [];
            }
        }
    }

    public function cover(mixed $poster, mixed $backdrop): ?UploadedFile
    {
        foreach ([[$poster, 'w780'], [$poster, 'w500'], [$backdrop, 'w1280'], [$backdrop, 'w780']] as [$path, $size]) {
            if (! is_string($path) || ! preg_match('~\A/[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)\z~i', $path)) {
                continue;
            }
            $response = $this->request()->get('https://image.tmdb.org/t/p/'.$size.$path);
            if ($response->status() === 404) {
                continue;
            }
            if (! $response->successful()) {
                throw new RuntimeException("O servidor de imagens do TMDB retornou HTTP {$response->status()}.");
            }
            $body = $response->body();
            if (strlen($body) > MediaRegistration::COVER_MAX_KIB * 1024) {
                continue;
            }
            $file = tempnam(sys_get_temp_dir(), 'cine-tmdb-');
            if ($file === false) {
                throw new RuntimeException('Não foi possível preparar a capa do TMDB.');
            }
            if (file_put_contents($file, $body) !== strlen($body)) {
                unlink($file);
                throw new RuntimeException('Não foi possível salvar a capa temporária do TMDB.');
            }
            $image = new UploadedFile($file, basename($path), test: true);
            if (Validator::make(['image' => $image], ['image' => 'required|'.MediaRegistration::COVER_RULES])->passes()) {
                return $image;
            }
            unlink($file);
        }

        return null;
    }

    private function request(): PendingRequest
    {
        return Http::withoutRedirecting()->connectTimeout(5)->timeout(20)->retry(
            3,
            static fn (int $attempt, Throwable $error): int => $error instanceof RequestException && $error->response->status() === 429
                ? min(30, max(2, (int) $error->response->header('Retry-After'))) * 1000
                : $attempt * 500,
            static fn (Throwable $error): bool => $error instanceof ConnectionException
                || ($error instanceof RequestException && ($error->response->status() === 429 || $error->response->serverError())),
            throw: false,
        );
    }
}
