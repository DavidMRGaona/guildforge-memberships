<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Resources\Pages\Page;
use Modules\Memberships\Domain\Enums\MemberStatus;

/**
 * Saying that a member left blocks their record and starts its retention period (memberships#122), so
 * a dialog says so first, when creating a record and when editing it. It is asked on the server, once the form is valid, whatever saved it.
 *
 * @property array<string, mixed>|null $data the form's
 *
 * @phpstan-require-extends Page
 */
trait ConfirmsLeaving
{
    /** Never public: only the dialog says it */
    protected bool $leavingConfirmed = false;

    /** Saves once the dialog is confirmed */
    abstract protected function saveConfirmed(): void;

    protected function afterValidate(): void
    {
        $leaves = MemberStatus::tryFrom((string) ($this->data['status'] ?? ''))?->hasLeft() ?? false;

        if ($leaves && ! $this->leavingConfirmed) {
            $this->mountAction('confirmLeaving');
            $this->halt();
        }
    }

    public function confirmLeavingAction(): Action
    {
        return Action::make('confirmLeaving')
            ->requiresConfirmation()
            ->color('danger')
            ->modalHeading(__('memberships::memberships.leaving.heading'))
            ->modalDescription(__('memberships::memberships.leaving.description'))
            ->modalSubmitActionLabel(__('memberships::memberships.leaving.confirm'))
            ->action(function (): void {
                $this->leavingConfirmed = true;
                $this->saveConfirmed();
            });
    }
}
