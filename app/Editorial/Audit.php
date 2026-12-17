<?php

namespace App\Editorial;

use Illuminate\Support\Facades\DB;

final class Audit
{
    /** @param array<string, int|string|null> $details */
    public static function record(?int $actor, string $action, string $resource, array $details = []): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $actor, 'action' => $action, 'resource' => $resource,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);
    }
}
