<?php

namespace App\Filament\Resources\KbDocumentResource\Pages;

use App\Filament\Resources\KbDocumentResource;
use Filament\Resources\Pages\ListRecords;

class ListKbDocuments extends ListRecords
{
    protected static string $resource = KbDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [KbDocumentResource::createAction()];
    }
}
