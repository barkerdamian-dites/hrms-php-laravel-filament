<?php

namespace App\Filament\Resources\LeavePolicyResource;

use App\Models\LeavePolicy;
use App\Settings\LongServiceLeaveSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

/**
 * Edits the government-wide long service rule for annual leave; the button shows the current rule.
 */
class LongServiceAction
{
    public static function make(): Action
    {
        return Action::make('longServiceLeave')
            ->label(fn (LongServiceLeaveSettings $settings): string => 'Long service: '.$settings->summary())
            ->icon(Heroicon::Trophy)
            ->color('gray')
            ->visible(fn (): bool => Gate::allows('update', new LeavePolicy))
            ->modalHeading('Extra annual leave for long service')
            ->modalDescription('Employees with enough unbroken service in their current employment get extra annual leave each leave year. This applies across all of Government, on top of the annual leave policy and its yearly cap.')
            ->modalWidth('xl')
            ->modalSubmitActionLabel('Save rule')
            ->fillForm(fn (LongServiceLeaveSettings $settings): array => ['years' => $settings->years, 'extra_days' => $settings->extra_days])
            ->schema([
                Grid::make(['default' => 1, 'sm' => 2])
                    ->schema([
                        TextInput::make('years')
                            ->label('Years of service')
                            ->suffix('years')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(60)
                            ->required()
                            ->helperText('Counted from the Hiring Date on the employee\'s page. If someone left and came back, that should be the date they came back.'),
                        TextInput::make('extra_days')
                            ->label('Extra annual leave')
                            ->suffix('days a year')
                            ->numeric()
                            ->step(0.5)
                            ->minValue(0)
                            ->maxValue(365)
                            ->required()
                            ->helperText('Added in full from the day they reach the years of service. Enter 0 to turn this off.'),
                    ]),
            ])
            ->action(function (array $data, LongServiceLeaveSettings $settings): void {
                $old = ['years' => $settings->years, 'extra_days' => $settings->extra_days];
                $new = ['years' => (int) $data['years'], 'extra_days' => (float) $data['extra_days']];

                if ($new !== $old) {
                    $settings->fill($new)->save();

                    activity('leave')
                        ->event('updated')
                        ->withProperties(['old' => $old, 'attributes' => $new])
                        ->log('Long service leave rule was updated');
                }

                Notification::make()->success()->title('Long service leave: '.$settings->summary())->send();
            });
    }
}
