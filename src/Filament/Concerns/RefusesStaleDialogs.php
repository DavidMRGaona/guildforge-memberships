<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Components\Attributes\Exposed;
use Livewire\Attributes\Locked;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Dialogs that never undo what somebody else did while they were open (memberships#127): opening one
 * keeps the fingerprint of its record, which whoever saves compares with the locked row.
 *
 * @phpstan-require-extends RelationManager
 */
trait RefusesStaleDialogs
{
    use TellsWhyNothingWasSaved;

    /** Fingerprint of the record the open dialog shows; the browser cannot change it */
    #[Locked]
    public ?string $read = null;

    /** That record */
    #[Locked]
    public ?string $readId = null;

    /** A tab left open shows nothing more once its member's record is blocked, except to whoever may see it */
    public function hydrateRefusesStaleDialogs(): void
    {
        $member = $this->getOwnerRecord();

        abort_if($member instanceof MemberModel && $member->isBlocked() && ! (auth()->user()?->can('viewBlocked', MemberModel::class) ?? false), 404);
    }

    protected function rememberWhatIsRead(MembershipFeeModel|MembershipModel $record): void
    {
        $this->read = $record->fingerprint();
        $this->readId = $record->id;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     */
    #[Exposed]
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        // What the previous dialog read says nothing about this one
        $this->read = null;
        $this->readId = null;

        return parent::mountAction($name, $arguments, $context);
    }

    /**
     * Filament closes the dialog of a record that is gone without a word: say so.
     *
     * @param  array<string, mixed>  $arguments
     */
    #[Exposed]
    public function callMountedAction(array $arguments = []): mixed
    {
        if ($this->readId !== null && $this->getRelationship()->getModel()->newQuery()->whereKey($this->readId)->doesntExist()) {
            $this->read = null;
            $this->readId = null;
            $this->tell('gone');
            $this->unmountAction();

            return null;
        }

        return parent::callMountedAction($arguments);
    }
}
