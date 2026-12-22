<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Concerns;

use Filament\Notifications\Notification;

/** Says why a form or a dialog opened before somebody else changed its record saved nothing. */
trait TellsWhyNothingWasSaved
{
    /** The texts of what is refused, by reason: `<key>.<reason>.title` and `.body` */
    abstract protected function refusalTexts(): string;

    protected function tell(string $reason): void
    {
        Notification::make()
            ->title(__("{$this->refusalTexts()}.{$reason}.title"))
            ->body(__("{$this->refusalTexts()}.{$reason}.body"))
            ->danger()
            ->persistent()
            ->send();
    }
}
