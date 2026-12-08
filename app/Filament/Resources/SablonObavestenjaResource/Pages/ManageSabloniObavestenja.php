<?php

namespace App\Filament\Resources\SablonObavestenjaResource\Pages;

use App\Filament\Resources\SablonObavestenjaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSabloniObavestenja extends ManageRecords
{
    protected static string $resource = SablonObavestenjaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Нови шаблон')
                ->modalWidth('3xl'),
        ];
    }
}
