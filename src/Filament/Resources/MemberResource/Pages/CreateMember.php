<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Resources\MemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;
use Modules\Memberships\Filament\Actions\SharedAddressActions;
use Modules\Memberships\Filament\Concerns\AsksBeforeSavingMember;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;

class CreateMember extends CreateRecord
{
    use AsksBeforeSavingMember;
    use HasKnowledgeGuideAction;

    protected static string $resource = MemberResource::class;

    public function getTitle(): string
    {
        return __('memberships::memberships.pages.create_member');
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return array_filter([
            $this->knowledgeGuideAction('memberships.panel.manage-members'),
        ]);
    }

    /** Whether «create another» was asked, for when a dialog is confirmed; the browser cannot change it */
    #[Locked]
    public bool $createsAnother = false;

    #[Exposed]
    public function create(bool $another = false): void
    {
        $this->createsAnother = $another;

        parent::create($another);
    }

    /** The next one is somebody else, to be asked about again */
    protected function afterCreate(): void
    {
        $member = $this->getRecord();

        if ($member instanceof MemberModel && $member->email_is_shared) {
            SharedAddressActions::log($member, true);
        }

        $this->sharedEmail = null;
        $this->leavingConfirmed = false;
    }

    protected function saveConfirmed(): void
    {
        $this->create($this->createsAnother);
    }

    protected function storedEmail(): ?string
    {
        return null;
    }

    protected function storedUserId(): ?string
    {
        return null;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
