<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Livewire\Attributes\Locked;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Repositories\MemberRepositoryInterface;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Support\FormerMemberTexts;

/**
 * What the member's form asks once it is valid, when creating a record and when editing it, on the
 * server and whatever saved it (memberships#122):
 *
 * - Somebody who comes back keeps their record, so a second one with the address or the account of a
 *   blocked record is refused. Families share an address: whoever sees blocked records may say it is
 *   somebody else.
 * - Saying that a member left blocks their record and starts its retention period: a dialog says so.
 *
 * @property array<string, mixed>|null $data the form's
 *
 * @phpstan-require-extends Page
 */
trait AsksBeforeSavingMember
{
    /** The address confirmed as somebody else's; the browser cannot say so, and another address asks again */
    #[Locked]
    public ?string $sharedEmail = null;

    /** Never public: only the dialog says it, and it is the last one */
    protected bool $leavingConfirmed = false;

    /** Saves again once a dialog is confirmed */
    abstract protected function saveConfirmed(): void;

    /** The record as it is stored, null for a new one */
    abstract protected function storedEmail(): ?string;

    abstract protected function storedUserId(): ?string;

    protected function afterValidate(): void
    {
        $this->refuseSecondRecord();

        if ($this->isLeaving() && ! $this->leavingConfirmed) {
            $this->ask('confirmLeaving');
        }
    }

    /** Instead of the dialog just confirmed, if any: closing that one would close this one too */
    private function ask(string $dialog): never
    {
        $this->replaceMountedAction($dialog);

        throw new Halt;
    }

    private function isLeaving(): bool
    {
        return MemberStatus::tryFrom((string) ($this->data['status'] ?? ''))?->hasLeft() ?? false;
    }

    private function refuseSecondRecord(): void
    {
        $email = mb_strtolower(trim((string) ($this->data['email'] ?? '')));
        $userId = (string) ($this->data['user_id'] ?? '');
        $members = app(MemberRepositoryInterface::class);

        // Only what this form brings: one saved before is nobody's second record now
        $newAccount = $userId !== '' && $userId !== $this->storedUserId();
        $newEmail = $email !== '' && $email !== mb_strtolower(trim((string) $this->storedEmail()));

        if ($newAccount && $members->hasBlockedRecord(null, $userId)) {
            $this->tellItExists();
        }

        if (! $newEmail || $email === $this->sharedEmail || ! $members->hasBlockedRecord($email, null)) {
            return;
        }

        if (! MemberResource::seesBlocked()) {
            $this->tellItExists();
        }

        $this->ask('confirmSomebodyElse');
    }

    private function tellItExists(): never
    {
        Notification::make()
            ->title(__('memberships::memberships.blocked_exists.title'))
            ->body(__('memberships::memberships.blocked_exists.body'))
            ->warning()
            ->persistent()
            ->send();

        throw new Halt;
    }

    public function confirmSomebodyElseAction(): Action
    {
        return Action::make('confirmSomebodyElse')
            ->requiresConfirmation()
            ->modalHeading(__('memberships::memberships.blocked_exists.confirm_heading'))
            ->modalDescription(__('memberships::memberships.blocked_exists.confirm_description'))
            ->modalSubmitActionLabel(__('memberships::memberships.blocked_exists.confirm'))
            ->visible(fn (): bool => MemberResource::seesBlocked())
            ->action(function (): void {
                $this->sharedEmail = mb_strtolower(trim((string) ($this->data['email'] ?? '')));
                $this->saveConfirmed();
            });
    }

    public function confirmLeavingAction(): Action
    {
        return Action::make('confirmLeaving')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(__('memberships::memberships.leaving.heading'))
            ->modalDescription(static fn (FormerMemberTexts $texts): string => $texts->leaving('description'))
            ->modalSubmitActionLabel(__('memberships::memberships.leaving.confirm'))
            ->action(function (): void {
                $this->leavingConfirmed = true;
                $this->saveConfirmed();
            });
    }
}
