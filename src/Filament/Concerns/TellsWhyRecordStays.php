<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use Filament\Resources\Pages\Page;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;
use Modules\Memberships\Domain\Enums\RecordEmptyingOutcome;
use Modules\Memberships\Filament\Actions\EmptyRecordAction;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRecordEmptier;

/**
 * Says why «Vaciar ficha» did nothing when somebody else changed the record while its dialog was open
 * (memberships#145). Filament closes the dialog of an action that is no longer allowed on its record, or
 * whose row is no longer in the list, without a word: it would look as if the record had been emptied.
 *
 * It only tells, and only whoever may empty records: allowing it is still for the policy and the emptier.
 *
 * @phpstan-require-extends Page
 */
trait TellsWhyRecordStays
{
    /** The record whose dialog was opened last, kept since Filament forgets it with its row; the browser cannot change it */
    #[Locked]
    public ?string $emptying = null;

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     */
    #[Exposed]
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        // What another dialog was about says nothing about this one
        $this->emptying = null;

        $mounted = parent::mountAction($name, $arguments, $context);

        if ($name === EmptyRecordAction::NAME) {
            $record = $this->getMountedAction()?->getRecord();
            $this->emptying = $record instanceof MemberModel ? $record->id : null;
        }

        return $mounted;
    }

    /** Whether the record of the open dialog can no longer be emptied, once it is told why */
    private function toldWhyRecordStays(): bool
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

        if ($this->mountedActions !== []) {
            $this->unmountAction();
        }

        return true;
    }

    /** Once the dialog has closed there is nothing left to tell; a box left unticked keeps it open */
    private function forgetClosedDialog(): void
    {
        if (blank($this->mountedActions)) {
            $this->emptying = null;
        }
    }
}
