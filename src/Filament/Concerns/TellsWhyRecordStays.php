<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;
use Modules\Memberships\Domain\Enums\LeavingDayCorrectionOutcome;
use Modules\Memberships\Domain\Enums\MemberRestorationOutcome;
use Modules\Memberships\Domain\Enums\RecordEmptyingOutcome;
use Modules\Memberships\Filament\Actions\CorrectLeavingDayAction;
use Modules\Memberships\Filament\Actions\EmptyRecordAction;
use Modules\Memberships\Filament\Actions\RestoreMemberActions;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRecordEmptier;
use Modules\Memberships\Infrastructure\Privacy\LeavingDayCorrector;
use Modules\Memberships\Infrastructure\Privacy\MemberRestorer;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * Says why «Vaciar ficha», «Restaurar» or «Corregir la fecha de baja» did nothing when somebody else changed
 * the record while its dialog was open (memberships#145, memberships#161, memberships#154). Filament closes
 * the dialog of an action that is no longer allowed on its record, or whose row is no longer in the list,
 * without a word: it would look as if it had been done.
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

    /** The same for «Corregir la fecha de baja» */
    #[Locked]
    public ?string $correcting = null;

    /** The real day its record had then, `Y-m-d`, null for an estimated one: whoever saves compares it with the locked row */
    #[Locked]
    public ?string $realDay = null;

    /**
     * The deleted records chosen when «Restaurar» was opened for several, by id: only these may come back
     * (memberships#165). Filament looks for them again when it is confirmed, with whatever the list has then.
     *
     * @var list<string>|null
     */
    #[Locked]
    public ?array $restoringSeveral = null;

    /**
     * The others chosen then, which stay as they are and are told: not deleted, or no longer in the list
     *
     * @var list<string>
     */
    #[Locked]
    public array $alsoChosen = [];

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
        $this->forgetSeveral();
        $this->correcting = null;
        $this->realDay = null;

        $mounted = parent::mountAction($name, $arguments, $context);

        if (in_array($name, [EmptyRecordAction::NAME, RestoreAction::getDefaultName()], true)) {
            // Several at once have no record of their own
            $record = $this->getMountedAction()?->getRecord();
            $memberId = $record instanceof MemberModel ? $record->id : null;

            if ($name === EmptyRecordAction::NAME) {
                $this->emptying = $memberId;
            } else {
                $this->restoring = $memberId;

                if (! $record instanceof MemberModel && $this instanceof ListMembers && $this->mountedActions !== []) {
                    $this->rememberSeveral($this);
                }
            }
        }

        if ($name === CorrectLeavingDayAction::NAME) {
            $record = $this->getMountedAction()?->getRecord();

            if ($record instanceof MemberModel) {
                $this->correcting = $record->id;
                $this->realDay = $record->realLeavingDay()?->format('Y-m-d');
            }
        }

        return $mounted;
    }

    /** Hundreds of ids would go back and forth with everything done in the page once the dialog is closed */
    public function dehydrateTellsWhyRecordStays(): void
    {
        if (blank($this->mountedActions)) {
            $this->forgetSeveral();
        }
    }

    public function realDayWhenOpened(): ?DateTimeImmutable
    {
        return $this->realDay === null ? null : CalendarDate::parse($this->realDay);
    }

    /** With «select all» the browser only knows those that are not chosen; ticked by hand, it may say any id */
    private function rememberSeveral(ListMembers $list): void
    {
        [$deleted, $others] = $list->getSelectedTableRecords()
            ->whereInstanceOf(MemberModel::class)
            ->partition(static fn (MemberModel $member): bool => $member->trashed());

        $this->restoringSeveral = array_values($deleted->map(static fn (MemberModel $member): string => $member->id)->all());
        $others = $others->map(static fn (MemberModel $member): string => $member->id)->all();
        $ticked = $list->isTrackingDeselectedTableRecords ? [] : array_filter($list->selectedTableRecords, is_string(...));
        $this->alsoChosen = array_values(array_unique([...$others, ...array_diff($ticked, $this->restoringSeveral)]));
    }

    private function forgetSeveral(): void
    {
        $this->restoringSeveral = null;
        $this->alsoChosen = [];
    }

    /** Whether what the open dialog is about can no longer be done, once it is told why */
    private function toldWhyRecordStays(): bool
    {
        return $this->toldWhyStaysDeleted() || $this->toldWhyStaysFull() || $this->toldWhyDayStays();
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

    private function toldWhyDayStays(): bool
    {
        $actor = auth()->user();
        $why = $this->correcting !== null && $actor instanceof UserModel ? app(LeavingDayCorrector::class)->whyNot($this->correcting, $actor) : null;

        // A day that is refused keeps the dialog open, so it is asked again each time
        if (! $why instanceof LeavingDayCorrectionOutcome || $why === LeavingDayCorrectionOutcome::NotAllowed) {
            return false;
        }

        $this->correcting = null;
        CorrectLeavingDayAction::tell($why);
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
            $this->correcting = null;
            $this->realDay = null;
        }
    }
}
