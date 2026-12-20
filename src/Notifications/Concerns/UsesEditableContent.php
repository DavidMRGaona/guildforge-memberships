<?php

declare(strict_types=1);

namespace Modules\Memberships\Notifications\Concerns;

use App\Application\Mail\Content\DTOs\MailContentBlock;
use App\Application\Mail\Content\DTOs\ResolvedMailContentDTO;
use App\Application\Mail\Content\Services\EditableMailContentInterface;
use App\Domain\Mail\Content\MailContentDocument;
use App\Notifications\Support\MailPart;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * What the association wrote for a membership mail (memberships#113, core#1005), asked for when
 * the mail is built in the queue worker; or, for the panel's preview, the unsaved content.
 */
trait UsesEditableContent
{
    private bool $previewing = false;

    private ?MailContentDocument $previewDocument = null;

    /**
     * The same notification for the panel's preview: this unsaved content (null: the original
     * text) instead of the stored one.
     */
    public function previewing(?MailContentDocument $document): static
    {
        $preview = clone $this;
        $preview->previewing = true;
        $preview->previewDocument = $document;

        return $preview;
    }

    /**
     * @param  array<string, string|null>  $values
     */
    private function editableContent(string $key, array $values): ResolvedMailContentDTO
    {
        $editable = app(EditableMailContentInterface::class);

        if (! $this->previewing) {
            return $editable->for($key, $values);
        }

        return $this->previewDocument instanceof MailContentDocument
            ? $editable->resolve($key, $this->previewDocument, $values)
            : ResolvedMailContentDTO::original();
    }

    /**
     * These mails close with Laravel's salutation, so the association's sign-off takes its place
     * rather than adding a line above it. Emptied, the mail keeps the generic closing every mail
     * without a salutation of its own gets.
     *
     * The sign-off may span lines: it goes in as a part with its own HTML and plain text, through
     * the view data (merged over the message's own `salutation`), since `salutation()` only takes
     * a string, which the view escapes.
     */
    private function editableSignOff(MailMessage $mail, ResolvedMailContentDTO $content, string $original): MailMessage
    {
        $signOff = $content->signOff;

        if (! $signOff instanceof MailContentBlock) {
            return $mail->salutation($original);
        }

        if (! $signOff->isEmpty()) {
            $mail->viewData['salutation'] = MailPart::of($signOff);
        }

        return $mail;
    }
}
