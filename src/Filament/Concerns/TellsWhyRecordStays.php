<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;
use Modules\Memberships\Domain\Enums\MemberRestorationOutcome;
use Modules\Memberships\Domain\Enums\RecordEmptyingOutcome;
use Modules\Memberships\Filament\Actions\EmptyRecordAction;
use Modules\Memberships\Filament\Actions\RestoreMemberActions;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRecordEmptier;
use Modules\Memberships\Infrastructure\Privacy\MemberRestorer;

/**
 * Says why «Vaciar ficha» or «Restaurar» did nothing when somebody else changed the record while its dialog
 * was open (memberships#145, memberships#161). Filament closes the dialog of an action that is no longer
 * allowed on its record, or whose row is no longer in the list, without a word: it would look as if it had
 * been done.
 *
 * It only tells, and only whoever may do it: allowing it is still for the policy and each service.
 *
 * @phpstan-require-extends Page
 */
trait TellsWhyRecordStays
{
    /** The record whose dialog was opened last, kept since Filament forgets it with its row; the browser cannot change it */
    #[Locked]
    public ?string $emptying = null;

    /** The same for «Restaurar» */
    #[Locked]
    public ?string $restoring = null;

    /** How many were chosen when «Restaurar» was opened for several: afterwards those emptied are no longer counted */
    #[Locked]
    public ?int $restoringSeveral = null;

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     */
    #[Exposed]
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        // What another dialog was about says nothing about this one
        $this->emptying = null;
        $this->restoring = null;
        $this->restoringSeveral = null;

        $mounted = parent::mountAction($name, $arguments, $context);

        if (in_array($name, [EmptyRecordAction::NAME, RestoreAction::getDefaultName()], true)) {
            // Several at once have no record of their own
            $record = $this->getMountedAction()?->getRecord();
            $memberId = $record instanceof MemberModel ? $record->id : null;

            if ($name === EmptyRecordAction::NAME) {
                $this->emptying = $memberId;
            } else {
                $this->restoring = $memberId;
                $this->restoringSeveral = ! $record instanceof MemberModel && $this instanceof ListMembers && $this->mountedActions !== []
                    ? $this->getSelectedTableRecordsQuery(shouldFetchSelectedRecords: false)->count()
                    : null;
            }
        }

        return $mounted;
    }

    /** Whether what the open dialog is about can no longer be done, once it is told why */
    private function toldWhyRecordStays(): bool
    {
        return $this->toldWhyStaysDeleted() || $this->toldWhyStaysFull();
    }

    private function toldWhyStaysDeleted(): bool
    {
        $memberId = $this->restoring;
        $this->restoring = null;
        $actor = auth()->user();
        $why = $memberId !== null && $actor instanceof UserModel ? app(MemberRestorer::class)->whyNot($memberId, $actor) : null;

        if (! $why instanceof MemberRestorationOutcome || $why === MemberRestorationOutcome::NotAllowed) {
            return false;
        }

        RestoreMemberActions::tell($why);
        $this->closeDialog();

        return true;
    }

    private function toldWhyStaysFull(): bool
    {
        $memberId = $this->emptying;
        $this->emptying = null;

        if ($memberId === null || ! (auth()->user()?->can('emptyRecords', MemberModel::class) ?? false)) {
            return false;
        }

        $why = app(FormerMemberRecordEmptier::class)->whyNot($memberId);

        // The others reach the action, which tells them
        if (! in_array($why, [RecordEmptyingOutcome::Gone, RecordEmptyingOutcome::AlreadyEmpty, RecordEmptyingOutcome::StillMember], true)) {
            // A box left unticked keeps the dialog open: asked again when it is confirmed
            $this->emptying = $memberId;

            return false;
        }

        EmptyRecordAction::tell($why);
        $this->closeDialog();

        return true;
    }

    private function closeDialog(): void
    {
        if ($this->mountedActions !== []) {
            $this->unmountAction();
        }
    }

    /** Once the dialog has closed there is nothing left to tell; a box left unticked keeps it open */
    private function forgetClosedDialog(): void
    {
        if (blank($this->mountedActions)) {
            $this->emptying = null;
            $this->restoring = null;
            $this->restoringSeveral = null;
        }
    }
}
