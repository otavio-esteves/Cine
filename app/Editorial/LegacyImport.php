<?php

namespace App\Editorial;

use App\Catalog\Catalog;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class LegacyImport
{
    /** @return array{created: int, existing: int, conflicts: list<string>} */
    public function execute(string $path, bool $apply): array
    {
        if (! is_file($path) || filesize($path) > 2_000_000) {
            throw new InvalidArgumentException('Informe um arquivo JSON de até 2 MB.');
        }
        $source = file_get_contents($path);
        if ($source === false) {
            throw new InvalidArgumentException('O arquivo de inventário não pôde ser lido.');
        }

        return $this->import(json_decode($source, true, flags: JSON_THROW_ON_ERROR), $apply);
    }

    /**
     * @param  (Closure(string, array): void)|null  $afterCreate
     * @return array{created: int, existing: int, conflicts: list<string>}
     */
    public function import(mixed $rows, bool $apply, ?Closure $afterCreate = null): array
    {
        $data = Validator::make(['rows' => $rows], [
            'rows' => 'required|array|list|max:5000',
            'rows.*' => 'required|array:legacy_id,slug,name,type,year,synopsis',
            'rows.*.legacy_id' => 'required|distinct|string|max:120|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'rows.*.slug' => 'required|distinct|string|max:120|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
            'rows.*.name' => 'required|string|max:255',
            'rows.*.type' => 'required|in:film,series',
            'rows.*.year' => 'required|integer|between:1880,2100',
            'rows.*.synopsis' => 'nullable|string|max:4000',
        ])->validate();
        $work = function () use ($data, $apply, $afterCreate): array {
            $table = DB::table('titles');
            $existing = (clone $table)->whereIn('legacy_id', array_column($data['rows'], 'legacy_id'))->pluck('legacy_id')->flip();
            $slugs = (clone $table)->whereIn('slug', array_column($data['rows'], 'slug'))->pluck('slug')->flip();
            $report = ['created' => 0, 'existing' => 0, 'conflicts' => []];
            foreach ($data['rows'] as $row) {
                if ($existing->has($row['legacy_id'])) {
                    $report['existing']++;

                    continue;
                }
                if ($slugs->has($row['slug'])) {
                    $report['conflicts'][] = $row['legacy_id'];

                    continue;
                }
                if ($apply) {
                    $id = Str::uuid()->toString();
                    $row['synopsis'] ??= '';
                    $created = (clone $table)->insertOrIgnore($row + [
                        'id' => $id, 'search_name' => Catalog::normalize($row['name']), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if ($created === 0) {
                        $report['conflicts'][] = $row['legacy_id'];

                        continue;
                    }
                    Audit::record(null, 'title.imported_draft', $id, ['legacy_id' => $row['legacy_id']]);
                    $afterCreate?->__invoke($id, $row);
                }
                $report['created']++;
            }

            return $report;
        };

        return $apply ? DB::transaction($work) : $work();
    }
}
