<?php

namespace App\Vod;

use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\IpUtils;

final class VodGateway
{
    private const LOCAL_UPLOAD_CHUNK_BYTES = 8 * 1024 * 1024;

    public function enabled(): bool
    {
        return (app()->environment('local', 'testing') || (app()->environment('production') && $this->gatewayOrigin() !== null
            && config('cine.vod_gateway_ips') !== []
            && array_all(config('cine.vod_gateway_ips'), fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false)))
            && filter_var(config('cine.vod_enabled'), FILTER_VALIDATE_BOOLEAN)
            && strlen((string) config('cine.vod_key')) >= 32
            && strlen((string) config('cine.vod_event_key')) >= 32
            && config('cine.vod_key') !== config('cine.vod_event_key');
    }

    public function provider(): string
    {
        return app()->environment('production') ? 'gateway' : 'local';
    }

    public function supports(string $provider): bool
    {
        return in_array($provider, $this->providers(), true);
    }

    /** @return list<string> */
    public function providers(): array
    {
        return app()->environment('local', 'testing') ? [$this->provider(), 'audit'] : [$this->provider()];
    }

    public function uploadLimit(): int
    {
        return max(1, (int) config('cine.vod_upload_max_bytes'));
    }

    public function uploadChunkSize(): ?int
    {
        return $this->provider() === 'local' && $this->uploadLimit() > self::LOCAL_UPLOAD_CHUNK_BYTES
            ? self::LOCAL_UPLOAD_CHUNK_BYTES : null;
    }

    public function path(string $scope, string $id, int $expiration, ?string $file = null): string
    {
        abort_unless($this->enabled() && Str::isUuid($id), 503);
        $signature = hash_hmac('sha256', "$scope|$id|$expiration", (string) config('cine.vod_key'));

        return "/vod/$scope/$id/$expiration/$signature".($file === null ? '' : "/$file");
    }

    public function acceptsInternal(?string $key, ?string $clientIp): bool
    {
        return $this->enabled() && $key !== null && hash_equals((string) config('cine.vod_key'), $key)
            && (! app()->environment('production') || ($clientIp !== null && IpUtils::checkIp($clientIp, config('cine.vod_gateway_ips'))));
    }

    public function acceptsEvent(string $timestamp, string $signature, string $body): bool
    {
        return $this->enabled() && ctype_digit($timestamp) && abs(now()->timestamp - (int) $timestamp) <= 300
            && hash_equals(hash_hmac('sha256', "$timestamp.$body", (string) config('cine.vod_event_key')), $signature);
    }

    /** @return array{state: string, sha256?: string, progress?: int, duration_seconds?: int} */
    public function status(string $id): array
    {
        if (! $this->enabled() || ! Str::isUuid($id)) {
            throw new RuntimeException('Provedor de vídeo indisponível.');
        }
        $origin = $this->provider() === 'local' ? 'http://vod:8099' : $this->gatewayOrigin();
        try {
            $response = Http::withToken((string) config('cine.vod_key'))->withoutRedirecting()
                ->connectTimeout(2)->timeout(4)->get("$origin/internal/status/$id")->throw();
        } catch (HttpClientException $error) {
            throw new RuntimeException('Não foi possível consultar o provedor de vídeo.', previous: $error);
        }
        $state = $response->json('state');
        $hash = $response->json('sha256');
        if ($state === 'processed' && is_string($hash) && preg_match('/^[0-9a-f]{64}$/D', $hash)) {
            $duration = $response->json('duration_seconds');

            return ['state' => $state, 'sha256' => $hash] + (is_int($duration) && $duration >= 1 && $duration <= 86400
                ? ['duration_seconds' => $duration] : []);
        }
        if (in_array($state, ['waiting', 'processing', 'failed'], true)) {
            $progress = $response->json('progress');

            return ['state' => $state] + ($state === 'processing' && is_int($progress) && $progress >= 0 && $progress < 100
                ? ['progress' => $progress] : []);
        }

        throw new RuntimeException('Estado do provedor de vídeo inválido.');
    }

    /** @return array<string, mixed>|null */
    public function storageInventory(): ?array
    {
        if (! $this->enabled() || $this->provider() !== 'local') {
            return null;
        }

        try {
            $data = Http::withToken((string) config('cine.vod_key'))->withoutRedirecting()
                ->connectTimeout(2)->timeout(8)->get('http://vod:8099/internal/storage')->throw()->json();
        } catch (HttpClientException) {
            return null;
        }
        if (! is_array($data)) {
            return null;
        }

        $rules = [
            'sampled_at' => 'required|integer|min:1',
            'volume.total' => 'required|integer|min:1',
            'allocated' => 'required|integer|min:0',
            'entries' => 'present|array|list',
            'entries.*.id' => 'required|uuid|distinct',
            'entries.*.state' => 'required|in:waiting,processing,processed,failed,unknown',
            'entries.*.format' => 'present|nullable|in:mkv,mp4',
            'entries.*.original_removable' => 'sometimes|boolean',
        ];
        foreach (['volume.used', 'volume.free', 'entries.*.files'] as $field) {
            $rules[$field] = 'required|integer|min:0';
        }
        foreach (['original', 'playback', 'light', 'audio', 'temporary', 'other'] as $group) {
            $rules['entries.*.bytes.'.$group] = 'required|integer|min:0';
        }
        $validator = Validator::make($data, $rules);

        return $validator->passes() ? $validator->validated() : null;
    }

    public function deleteStoredVideo(string $version): int
    {
        return $this->deleteStorage($version, '');
    }

    public function deleteStoredOriginal(string $version): int
    {
        return $this->deleteStorage($version, '/original');
    }

    private function deleteStorage(string $version, string $suffix): int
    {
        if (! $this->enabled() || $this->provider() !== 'local' || ! Str::isUuid($version)) {
            return 503;
        }

        try {
            return Http::withToken((string) config('cine.vod_key'))->withoutRedirecting()
                ->connectTimeout(2)->timeout(15)->delete("http://vod:8099/internal/storage/{$version}{$suffix}")->status();
        } catch (HttpClientException) {
            return 503;
        }
    }

    private function gatewayOrigin(): ?string
    {
        $url = rtrim((string) config('cine.vod_gateway_url'), '/');
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) && ($parts['scheme'] ?? null) === 'https'
            && array_diff(array_keys($parts), ['scheme', 'host', 'port']) === [] ? $url : null;
    }
}
