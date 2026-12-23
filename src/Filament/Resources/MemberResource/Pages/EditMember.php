<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Resources\MemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Modules\Memberships\Filament\Actions\ReactivateMemberAction;
use Modules\Memberships\Filament\Actions\SharedAddressActions;
use Modules\Memberships\Filament\Concerns\AsksBeforeSavingMember;
use Modules\Memberships\Filament\Concerns\RefusesStaleRecord;
use Modules\Memberships\Filament\RelationManagers\FeesRelationManager;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\SharedAddresses;

class EditMember extends EditRecord
{
    use AsksBeforeSavingMember;
    use HasKnowledgeGuideAction;
    use RefusesStaleRecord {
        beforeSave as private refuseStale;
    }

    protected static string $resource = MemberResource::class;

    public function getTitle(): string
    {
        return $this->isBlocked()
            ? __('memberships::memberships.pages.blocked_member')
            : __('memberships::memberships.pages.edit_member');
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getContentTabLabel(): ?string
    {
        return __('memberships::memberships.tabs.member_data');
    }

    protected function getHeaderActions(): array
    {
        return array_filter([
            DeleteAction::make()
                ->modalDescription(__('memberships::memberships.leaving.delete_description'))
                ->hidden(fn (): bool => $this->isBlocked()),
            RestoreAction::make(),
            ReactivateMemberAction::make(),
            ...SharedAddressActions::make(),
            $this->knowledgeGuideAction('memberships.panel.memberships'),
        ]);
    }

    /**
     * @return array<Action|ActionGroup>
     */
    protected function getFormActions(): array
    {
        return $this->isBlocked() ? [] : parent::getFormActions();
    }

    protected function beforeSave(): void
    {
        $member = $this->getRecord();

        if ($member instanceof MemberModel) {
            // Another address marks those left with this one
            SharedAddresses::lockTogether([$member->id]);
        }

        $this->refuseStale();
    }

    protected function saveConfirmed(): void
    {
        $this->save();
    }

    protected function storedEmail(): ?string
    {
        $member = $this->getRecord();

        return $member instanceof MemberModel ? $member->email : null;
    }

    protected function storedUserId(): ?string
    {
        $member = $this->getRecord();

        return $member instanceof MemberModel ? $member->user_id : null;
    }

    protected function refusalTexts(): string
    {
        return 'memberships::memberships.member_refused';
    }

    private function isBlocked(): bool
    {
        $member = $this->getRecord();

        return $member instanceof MemberModel && $member->isBlocked();
    }

    public function getRelationManagers(): array
    {
        return [
            MembershipsRelationManager::class,
            FeesRelationManager::class,
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
