<?php

namespace App\Filament\Resources\EmployerShifts\Schemas;

use App\Models\Employer;
use App\Models\Shift;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;

class EmployerShiftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('employer_id')
                    ->native(false)
                    ->label('Employee')
                    ->relationship('employer', 'full_name')
                    ->getOptionLabelFromRecordUsing(fn (Employer $record) => $record->getTranslation('full_name', 'en'))
                    ->required()
                    ->searchable()
                    ->preload()
                    ->live(),
                Select::make('shift_id')
                    ->native(false)
                    ->label('Shift')
                    ->options(function ($get) {
                        $ministryId = Employer::find($get('employer_id'))?->ministry_id;
                        if (! $ministryId) {
                            return [];
                        }

                        return Shift::where('ministry_id', $ministryId)
                            ->get()
                            ->mapWithKeys(fn (Shift $s) => [
                                $s->id => $s->getTranslation('name', 'en').' ('.$s->code.' · '.$s->start_time.' – '.$s->end_time.')',
                            ]);
                    })
                    ->required()
                    ->helperText('Only shifts from the selected employee\'s ministry are listed. If you can\'t find a shift, make sure the employee\'s ministry is set correctly.'),
                DatePicker::make('effective_from')
                    ->native(false)
                    ->required(),
                DatePicker::make('effective_to')
                    ->native(false)
                    ->helperText('Leave empty if this is the current active shift.')
                    ->nullable(),
            ]);
    }
}
