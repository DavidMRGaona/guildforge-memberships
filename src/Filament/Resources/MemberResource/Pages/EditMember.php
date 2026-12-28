<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Resources\MemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Components\Attributes\Exposed;
use Modules\Memberships\Filament\Actions\CorrectLeavingDayAction;
use Modules\Memberships\Filament\Actions\EmptyRecordAction;
use Modules\Memberships\Filament\Actions\ReactivateMemberAction;
use Modules\Memberships\Filament\Actions\RestoreMemberActions;
use Modules\Memberships\Filament\Actions\SharedAddressActions;
use Modules\Memberships\Filament\Concerns\AsksBeforeSavingMember;
use Modules\Memberships\Filament\Concerns\RefusesStaleRecord;
use Modules\Memberships\Filament\Concerns\TellsWhyRecordStays;
use Modules\Memberships\Filament\RelationManagers\FeesRelationManager;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Support\FormerMemberTexts;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\SharedAddresses;

class EditMember extends EditRecord
{
    use AsksBeforeSavingMember;
    use HasKnowledgeGuideAction;
    use RefusesStaleRecord {
        beforeSave as private refuseStale;
    }
    use TellsWhyRecordStays;

    protected static string $resource = MemberResource::class;

    /** The box as it was stored before saving */
    protected bool $wasShared = false;

    public function getTitle(): string
    {
        return $this->isBlocked()
            ? __('memberships::memberships.pages.blocked_member')
            : __('memberships::memberships.pages.edit_member');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    #[Exposed]
    public function callMountedAction(array $arguments = []): mixed
    {
        if ($this->toldWhyRecordStays()) {
            // What the page shows is no longer so
            $this->redirect(MemberResource::getUrl('edit', ['record' => $this->getRecord()]));

            return null;
        }

        $result = parent::callMountedAction($arguments);
        $this->forgetClosedDialog();

        return $result;
    }

    /** Of a blocked record, when it loses its data */
    public function getSubheading(): ?string
    {
        $member = $this->getRecord();

        return $member instanceof MemberModel ? app(FormerMemberTexts::class)->whenEmptied($member) : null;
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
                ->modalDescription(static fn (FormerMemberTexts $texts): string => $texts->leaving('delete_description'))
                ->hidden(fn (): bool => $this->isBlocked()),
            RestoreMemberActions::one(),
            ReactivateMemberAction::make(),
            CorrectLeavingDayAction::make(),
            ...SharedAddressActions::make(),
            EmptyRecordAction::make(),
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
        $this->wasShared = $member instanceof MemberModel && $member->email_is_shared;
    }

    /**
     * The record may have been marked by itself, when it lost its account, with the box still empty: saving
     * again would take the mark off.
     */
    protected function afterSave(): void
    {
        $member = $this->getRecord();

        if (! $member instanceof MemberModel) {
            return;
        }

        $asked = (bool) ($this->data['email_is_shared'] ?? false);

        if ($asked !== $this->wasShared && $asked === $member->email_is_shared) {
            SharedAddressActions::log($member, $asked);
        }

        $this->refreshFormData(['email_is_shared']);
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
