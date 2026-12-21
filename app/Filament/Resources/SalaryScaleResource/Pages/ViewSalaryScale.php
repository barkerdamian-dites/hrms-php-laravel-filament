<?php

namespace App\Filament\Resources\SalaryScaleResource\Pages;

use App\Filament\Resources\SalaryScaleResource;
use App\Models\SalaryScale;
use App\Services\SalaryScaleService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

/**
 * Shows a salary scale as a grade × step grid whose cells are edited in place.
 *
 * @property SalaryScale $record
 */
class ViewSalaryScale extends ViewRecord
{
    protected static string $resource = SalaryScaleResource::class;

    /** @var array<int, array{grade: string, amounts: array<int, string>}> One row per grade; amounts[0] is step 1. */
    public array $rows = [];

    public int $stepCount = 9;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->loadGrid();
    }

    public function canEditGrid(): bool
    {
        return auth()->user()?->can('update', $this->record) ?? false;
    }

    public function loadGrid(): void
    {
        $matrix = $this->record->matrix();
        $highestStep = collect($matrix)->flatMap(fn (array $amounts): array => array_keys($amounts))->max() ?? 0;
        $this->stepCount = max($this->record->max_step, $highestStep, 1);

        $this->rows = collect($matrix)->map(fn (array $amounts, string|int $grade): array => [
            'grade' => (string) $grade,
            'amounts' => array_map(
                fn (int $step): string => isset($amounts[$step]) ? $this->formatAmount($amounts[$step]) : '',
                range(1, $this->stepCount),
            ),
        ])->values()->all();

        $this->resetValidation();
    }

    public function addGrade(): void
    {
        $this->rows[] = ['grade' => '', 'amounts' => array_fill(0, $this->stepCount, '')];
    }

    public function removeGrade(int $index): void
    {
        unset($this->rows[$index]);
        $this->rows = array_values($this->rows);
    }

    public function addStep(): void
    {
        $this->stepCount++;

        foreach ($this->rows as &$row) {
            $row['amounts'][] = '';
        }
    }

    public function removeStep(): void
    {
        if ($this->stepCount <= 1) {
            return;
        }

        $this->stepCount--;

        foreach ($this->rows as &$row) {
            $row['amounts'] = array_slice($row['amounts'], 0, $this->stepCount);
        }
    }

    /**
     * Fill the grid from a block copied out of a spreadsheet (tab-separated, one line per row),
     * starting at the cell it was pasted into. Column -1 is the grade column. Adds rows and steps as needed.
     */
    public function pasteBlock(int $row, int $column, string $text): void
    {
        abort_unless($this->canEditGrid(), 403);

        $lines = array_slice(array_values(array_filter(
            preg_split('/\r\n|\r|\n/', $text) ?: [],
            fn (string $line): bool => trim($line) !== '',
        )), 0, 200);

        foreach ($lines as $lineIndex => $line) {
            $targetRow = $row + $lineIndex;

            while ($targetRow >= count($this->rows)) {
                $this->addGrade();
            }

            foreach (array_slice(explode("\t", $line), 0, 50) as $cellIndex => $cell) {
                $targetColumn = $column + $cellIndex;

                if ($targetColumn < 0) {
                    $this->rows[$targetRow]['grade'] = trim($cell);

                    continue;
                }

                while ($targetColumn >= $this->stepCount) {
                    $this->addStep();
                }

                $this->rows[$targetRow]['amounts'][$targetColumn] = str_replace([',', ' ', '$'], '', trim($cell));
            }
        }
    }

    public function saveGrid(): void
    {
        abort_unless($this->canEditGrid(), 403);

        foreach ($this->rows as &$row) {
            $row['grade'] = trim((string) $row['grade']);
            $row['amounts'] = array_map(fn ($amount): string => str_replace([',', ' '], '', trim((string) $amount)), $row['amounts']);
        }
        unset($row);

        $this->validate([
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.grade' => ['required', 'string', 'max:20', 'distinct'],
            'rows.*.amounts.*' => ['nullable', 'numeric', 'min:0'],
        ], [
            'rows.required' => 'Add at least one grade.',
            'rows.*.grade.required' => 'Every row needs a grade.',
            'rows.*.grade.distinct' => 'This grade appears twice.',
            'rows.*.amounts.*.numeric' => 'Not a number.',
        ]);

        $points = [];

        foreach ($this->rows as $row) {
            foreach ($row['amounts'] as $index => $amount) {
                if ($amount !== '') {
                    $points[] = ['grade' => $row['grade'], 'step' => $index + 1, 'amount' => (float) $amount];
                }
            }
        }

        if ($points === []) {
            throw ValidationException::withMessages(['rows' => 'Enter at least one amount.']);
        }

        app(SalaryScaleService::class)->replacePoints($this->record, $points, $this->stepCount);
        $this->record->refresh();
        $this->loadGrid();

        Notification::make()
            ->success()
            ->title('Salary scale saved')
            ->body(SalaryScaleResource::statusLabel($this->record) === 'In force'
                ? 'Use "Apply to employees" to pay the new amounts now; otherwise they are picked up at the next increment or revision.'
                : null)
            ->send();
    }

    private function formatAmount(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->applyAction(),
            $this->replaceAmountsAction(),
            Actions\EditAction::make()->label('Edit details'),
        ];
    }

    private function applyAction(): Actions\Action
    {
        return Actions\Action::make('apply')
            ->label('Apply to employees')
            ->icon(Heroicon::UserGroup)
            ->authorize(fn (SalaryScale $record): bool => auth()->user()->can('update', $record))
            ->visible(fn (SalaryScale $record): bool => SalaryScaleResource::statusLabel($record) === 'In force')
            ->requiresConfirmation()
            ->modalDescription(fn (SalaryScale $record): string => 'Everyone on the salary scale is paid this version\'s amount for their grade and step from '.$record->effective_from->toFormattedDateString().'. This also happens automatically overnight when a new version comes into force.')
            ->action(function (SalaryScale $record): void {
                $count = app(SalaryScaleService::class)->applyRevision($record);

                Notification::make()->success()->title("Salary updated for {$count} employees")->send();
            });
    }

    private function replaceAmountsAction(): Actions\Action
    {
        return Actions\Action::make('replaceAmounts')
            ->label('Replace from file')
            ->icon(Heroicon::ArrowUpTray)
            ->color('gray')
            ->authorize(fn (SalaryScale $record): bool => auth()->user()->can('update', $record))
            ->modalDescription('Every grade and amount on this scale is replaced by the file\'s contents. Salaries already paid are not changed until the scale is applied.')
            ->schema([SalaryScaleResource::fileUpload()])
            ->action(function (array $data, SalaryScale $record, Actions\Action $action): void {
                $parsed = SalaryScaleResource::readUpload($data);

                if ($parsed === null) {
                    $action->halt();
                }

                app(SalaryScaleService::class)->replacePoints($record, $parsed['points']);
                $this->record->refresh();
                $this->loadGrid();

                Notification::make()->success()->title('Amounts replaced')->body(count($parsed['grades']).' grades, steps 1–'.$parsed['max_step'].'.')->send();
            });
    }
}
