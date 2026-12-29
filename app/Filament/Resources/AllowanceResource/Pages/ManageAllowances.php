<?php

namespace App\Filament\Resources\AllowanceResource\Pages;

use App\Enums\ActingAllowanceRule;
use App\Filament\Resources\AllowanceResource;
use App\Models\Allowance;
use App\Settings\AllowanceSettings;
use Filament\Actions;
use Filament\Forms\Components\Radio;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ManageAllowances extends ManageRecords
{
    protected static string $resource = AllowanceResource::class;

    public function getSubheading(): string
    {
        return 'The kinds of allowance you pay. Choose who gets them on each position, and make exceptions under Pay on the employee.';
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->actingPolicyAction(),
            Actions\CreateAction::make(),
        ];
    }

    /** The government-wide rule for allowances during acting appointments; the button shows the current choice. */
    private function actingPolicyAction(): Actions\Action
    {
        return Actions\Action::make('actingPolicy')
            ->label(fn (AllowanceSettings $settings): string => 'While acting: '.$settings->acting_rule->getLabel())
            ->icon(Heroicon::ArrowsRightLeft)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('update', new Allowance))
            ->modalHeading('Allowances while acting')
            ->modalDescription('What happens to an employee\'s allowances while they act in another position. This applies across all of Government, including to people acting now.')
            ->modalWidth('2xl')
            ->modalSubmitActionLabel('Save policy')
            ->fillForm(fn (AllowanceSettings $settings): array => ['acting_rule' => $settings->acting_rule->value])
            ->schema([
                Radio::make('acting_rule')
                    ->hiddenLabel()
                    ->options(ActingAllowanceRule::class)
                    ->required(),
            ])
            ->action(function (array $data, AllowanceSettings $settings): void {
                $rule = $data['acting_rule'] instanceof ActingAllowanceRule ? $data['acting_rule'] : ActingAllowanceRule::from($data['acting_rule']);
                $previous = $settings->acting_rule;

                if ($rule !== $previous) {
                    $settings->acting_rule = $rule;
                    $settings->save();

                    activity('payroll')
                        ->event('updated')
                        ->withProperties(['old' => ['acting_rule' => $previous->value], 'attributes' => ['acting_rule' => $rule->value]])
                        ->log('Acting allowance policy was updated');
                }

                Notification::make()->success()->title('Allowances while acting: '.$rule->getLabel())->send();
            });
    }
}
