<?php

use App\Enums\AllowanceIcon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pay templates used to hold allowances as "earning" items. Move them to positions and employees without
 * changing what anyone is paid, so an allowance is never paid twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        $items = DB::table('salary_structure_items')->where('type', 'earning')->orderBy('id')->get();

        if ($items->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($items): void {
            $templates = $this->templates($items);
            $current = $this->currentTemplates();
            $positions = $this->positionTemplates($current);

            foreach ($positions as $positionId => $templateId) {
                foreach ($templates[$templateId] ?? [] as $allowanceId => $setting) {
                    DB::table('position_allowances')->insert(['position_id' => $positionId, 'allowance_id' => $allowanceId, ...$setting, ...$this->timestamps()]);
                }
            }

            foreach ($current as $employee) {
                $paid = $templates[$employee->salary_structure_id] ?? [];
                $default = $templates[$positions[$employee->position_id] ?? null] ?? [];

                foreach ($paid as $allowanceId => $setting) {
                    if (($default[$allowanceId] ?? null) !== $setting) {
                        DB::table('employer_allowances')->insert(['employer_id' => $employee->employer_id, 'allowance_id' => $allowanceId, 'is_excluded' => false, ...$setting, ...$this->timestamps()]);
                    }
                }

                foreach (array_keys(array_diff_key($default, $paid)) as $allowanceId) {
                    DB::table('employer_allowances')->insert(['employer_id' => $employee->employer_id, 'allowance_id' => $allowanceId, 'is_excluded' => true, ...$this->timestamps()]);
                }
            }

            DB::table('salary_structure_items')->whereIn('id', $items->pluck('id'))->delete();
        });
    }

    /** The moved items are not put back: restore a backup to return to allowances in pay templates. */
    public function down(): void {}

    /**
     * Create one allowance per distinct name.
     *
     * @param  Collection<int, object>  $items
     * @return array<int, array<int, array{calculation_type: string, value: float}>> Settings by template, then allowance.
     */
    private function templates(Collection $items): array
    {
        $ids = [];
        $templates = [];

        foreach ($items as $item) {
            $name = json_decode($item->name, true)['en'] ?? $item->name;
            $key = mb_strtolower(trim($name));
            $setting = ['calculation_type' => $item->calculation_type, 'value' => (float) $item->value];

            // The same name twice in one template is two payments: keep both.
            for ($number = 2; isset($ids[$key], $templates[$item->salary_structure_id][$ids[$key]]); $number++) {
                $key = mb_strtolower(trim($name))." {$number}";
                $item->name = json_encode(['en' => "{$name} {$number}"], JSON_UNESCAPED_UNICODE);
            }

            $ids[$key] ??= DB::table('allowances')->insertGetId([
                'name' => $item->name,
                'icon' => AllowanceIcon::guess($name)->value,
                ...$setting,
                ...$this->timestamps(),
            ]);

            $templates[$item->salary_structure_id][$ids[$key]] = $setting;
        }

        return $templates;
    }

    /** @return Collection<int, object> The pay template each employee is on now, or will start on. */
    private function currentTemplates(): Collection
    {
        $today = today()->toDateString();

        return DB::table('employer_compensation')
            ->join('employers', 'employers.id', '=', 'employer_compensation.employer_id')
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $today))
            ->orderBy('effective_from')
            ->orderBy('employer_compensation.id')
            ->get(['employer_id', 'position_id', 'salary_structure_id', 'effective_from'])
            ->groupBy('employer_id')
            ->map(fn (Collection $rows): object => $rows->last(fn (object $row): bool => substr($row->effective_from, 0, 10) <= $today) ?? $rows->first())
            ->values();
    }

    /**
     * A position's own template, or the one shared by everybody holding it.
     *
     * @param  Collection<int, object>  $current
     * @return array<int, int>
     */
    private function positionTemplates(Collection $current): array
    {
        $shared = $current->whereNotNull('position_id')
            ->groupBy('position_id')
            ->map(fn (Collection $holders) => $holders->pluck('salary_structure_id')->unique())
            ->filter(fn (Collection $templates): bool => $templates->count() === 1)
            ->map(fn (Collection $templates): int => (int) $templates->first())
            ->all();

        return DB::table('positions')->whereNotNull('salary_structure_id')->pluck('salary_structure_id', 'id')->map(fn ($id): int => (int) $id)->all() + $shared;
    }

    /** @return array<string, mixed> */
    private function timestamps(): array
    {
        return ['created_at' => now(), 'updated_at' => now()];
    }
};
