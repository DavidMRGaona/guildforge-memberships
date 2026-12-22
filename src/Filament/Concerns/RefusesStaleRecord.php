<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use LogicException;
use Modules\Memberships\Domain\Exceptions\ChangedMeanwhileException;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;

/**
 * Edit pages that never undo what somebody else did while they were open (memberships#128): the panel
 * writes every field of the form, so filling it keeps the fingerprint of the record and saving compares
 * it with the locked row. The page stays as it is, with what was written, until it is loaded again.
 *
 * @phpstan-require-extends EditRecord
 */
trait RefusesStaleRecord
{
    use TellsWhyNothingWasSaved;

    /** The row is locked until it is written */
    protected ?bool $hasDatabaseTransactions = true;

    /** Fingerprint of the record the form was filled with; the browser cannot change it */
    #[Locked]
    public ?string $read = null;

    protected function afterFill(): void
    {
        $this->read = $this->editedRecord()->fingerprint();
    }

    protected function beforeSave(): void
    {
        $record = $this->editedRecord();

        try {
            $record::lockUnchanged($record->id, (string) $this->read);
        } catch (ChangedMeanwhileException) {
            $this->tell('changed');
            $this->halt();
        }

        // A deleted member is not found here either
        if ($record::query()->whereKey($record->id)->doesntExist()) {
            $this->tell('gone');
            $this->halt();
        }

        $record->refresh();
    }

    /**
     * What this page has just written is what it knows now: a second click is nobody else's change.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data);
        // Read again: the model keeps what was written as PHP gave it, not as the database stores it
        $this->read = $this->editedRecord()->fresh()?->fingerprint();

        return $record;
    }

    private function editedRecord(): FeeStructureModel|MemberModel
    {
        $record = $this->getRecord();

        if (! $record instanceof MemberModel && ! $record instanceof FeeStructureModel) {
            throw new LogicException('Unknown record: '.$record::class);
        }

        return $record;
    }
}
