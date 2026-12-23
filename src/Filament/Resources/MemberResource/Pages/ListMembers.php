<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Resources\MemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Schema;
use Filament\View\PanelsRenderHook;
use Illuminate\Validation\ValidationException;
use Modules\Memberships\Filament\Actions\ImportMembersAction;
use Modules\Memberships\Filament\Concerns\TellsWhyRecordStays;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Support\FormerMembersNotice;

class ListMembers extends ListRecords
{
    use HasKnowledgeGuideAction;
    use TellsWhyRecordStays;

    protected static string $resource = MemberResource::class;

    /** Filament's own content, below the notice of who is not in the list (memberships#145) */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Group::make(fn (): array => [app(FormerMembersNotice::class)->callout(filled($this->getTableFilterState(MemberResource::BLOCKED_FILTER)['value'] ?? null))]),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    /**
     * A confirmation of «Importar socios» refused by validation forgets its upload, so the
     * file does not stay behind until the dialog is tried again.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function callMountedAction(array $arguments = []): mixed
    {
        if ($this->toldWhyRecordStays()) {
            return null;
        }

        try {
            $result = parent::callMountedAction($arguments);
            $this->forgetClosedDialog();

            return $result;
        } catch (ValidationException $exception) {
            ImportMembersAction::forgetAfterFailedConfirmation($this);

            throw $exception;
        }
    }

    protected function getHeaderActions(): array
    {
        return array_filter([
            CreateAction::make()
                ->label(__('memberships::memberships.pages.create_member')),
            ImportMembersAction::make(),
            $this->knowledgeGuideAction('memberships.panel.overview'),
        ]);
    }
}
