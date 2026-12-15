<?php

namespace App\Services;

use App\Models\Hamlet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HamletLocationService
{
    public const RT_COUNT = 5;
    public const RW_COUNT = 10;

    public function options(bool $activeOnly = true): Collection
    {
        $valuesByHamlet = [];

        foreach (['beneficiaries', 'users'] as $table) {
            if (!Schema::hasTable($table) || !Schema::hasColumns($table, ['hamlet_id', 'rt', 'rw'])) {
                continue;
            }

            foreach (DB::table($table)
                ->whereNotNull('hamlet_id')
                ->get(['hamlet_id', 'rt', 'rw']) as $row) {
                $hamletId = (int) $row->hamlet_id;
                $valuesByHamlet[$hamletId]['rt'][] = $row->rt;
                $valuesByHamlet[$hamletId]['rw'][] = $row->rw;
            }
        }

        $hamlets = Hamlet::query()->orderBy('name');
        if ($activeOnly) {
            $hamlets->where('status', 'active');
        }

        $defaultRt = $this->range(self::RT_COUNT);
        $defaultRw = $this->range(self::RW_COUNT);

        return $hamlets->get()->map(function (Hamlet $hamlet) use ($valuesByHamlet, $defaultRt, $defaultRw): array {
            $values = $valuesByHamlet[$hamlet->id] ?? [];

            return array_merge($hamlet->toArray(), [
                'rt_values' => $this->sortValues(array_merge($defaultRt, $values['rt'] ?? [])),
                'rw_values' => $this->sortValues(array_merge($defaultRw, $values['rw'] ?? [])),
            ]);
        });
    }

    /** ['01', '02', ..., sprintf('%02d', $max)] */
    private function range(int $max): array
    {
        return array_map(fn (int $n) => sprintf('%02d', $n), range(1, $max));
    }

    private function sortValues(array $values): array
    {
        $values = array_map(function ($value) {
            $value = trim((string) $value);
            // Samakan "1" dan "01" menjadi "01" agar tidak dobel
            return ctype_digit($value) ? str_pad($value, 2, '0', STR_PAD_LEFT) : $value;
        }, $values);

        $values = array_values(array_unique(array_filter($values, fn (string $v) => $v !== '')));
        usort($values, 'strnatcasecmp');

        return $values;
    }
}