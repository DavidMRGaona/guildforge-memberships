<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Resources\MemberResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Modules\Memberships\Domain\Repositories\MemberRepositoryInterface;
use Modules\Memberships\Filament\Concerns\ConfirmsLeaving;
use Modules\Memberships\Filament\Resources\MemberResource;

class CreateMember extends CreateRecord
{
    use ConfirmsLeaving;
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

    /**
     * Somebody who comes back keeps their record: a second one would leave their history behind.
     */
    protected function beforeCreate(): void
    {
        $email = $this->data['email'] ?? null;
        $userId = $this->data['user_id'] ?? null;

        if (! app(MemberRepositoryInterface::class)->hasBlockedRecord(is_string($email) ? $email : null, is_string($userId) ? $userId : null)) {
            return;
        }

        Notification::make()
            ->title(__('memberships::memberships.blocked_exists.title'))
            ->body(__('memberships::memberships.blocked_exists.body'))
            ->warning()
            ->persistent()
            ->send();

        $this->halt();
    }

    protected function saveConfirmed(): void
    {
        $this->create();
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
