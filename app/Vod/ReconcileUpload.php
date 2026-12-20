<?php

namespace App\Vod;

use Illuminate\Contracts\Queue\ShouldQueue;

final class ReconcileUpload implements ShouldQueue
{
    public int $timeout = 12;

    public function __construct(public readonly string $version) {}

    public function handle(Reconcile $reconcile, VodGateway $vod): void
    {
        $reconcile->run($vod, $this->version);
    }
}
