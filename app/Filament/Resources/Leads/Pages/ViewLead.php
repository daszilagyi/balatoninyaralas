<?php

namespace App\Filament\Resources\Leads\Pages;

use App\Filament\Resources\Leads\Actions\NewsletterActions;
use App\Filament\Resources\Leads\Actions\PlanActions;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\Leads\Tables\LeadsTable;
use App\Models\LandingSubmission;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

/**
 * @property LandingSubmission $record
 */
class ViewLead extends ViewRecord
{
    protected static string $resource = LeadResource::class;

    public function getTitle(): string
    {
        return ($this->record->name ?: $this->record->email).' – '.$this->record->created_at->format('Y. m. d. H:i');
    }

    protected function getHeaderActions(): array
    {
        return [
            LeadsTable::statusAction(),
            NewsletterActions::single(),
            ...PlanActions::all(),
            DeleteAction::make(),
        ];
    }
}
