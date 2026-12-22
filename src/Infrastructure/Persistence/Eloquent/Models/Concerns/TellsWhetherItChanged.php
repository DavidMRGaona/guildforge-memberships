<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Modules\Memberships\Domain\Exceptions\ChangedMeanwhileException;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;

/**
 * Tells whether somebody changed a record since a form read it, so saving the form never undoes what
 * they did (memberships#127).
 *
 * @phpstan-require-extends Model
 */
trait TellsWhetherItChanged
{
    /**
     * Of everything stored that can be written, notes included, as the database gave it: what a cast
     * cannot read counts too.
     */
    public function fingerprint(): string
    {
        $stored = Arr::only((array) $this->getRawOriginal(), $this->getFillable());
        ksort($stored);

        return hash('sha256', serialize($stored));
    }

    /**
     * Locks the record until the transaction ends and compares it with what was read. Whether it is
     * still there is for the caller to say.
     *
     * @param  string  $read  the fingerprint() of the record the form was opened with
     *
     * @throws ChangedMeanwhileException
     */
    public static function lockUnchanged(string $id, string $read): void
    {
        // One blocked meanwhile did change
        $record = static::query()->withoutGlobalScope(WithoutBlockedMembers::class)->whereKey($id)->lockForUpdate()->first();

        if ($record instanceof static && ! hash_equals($record->fingerprint(), $read)) {
            throw ChangedMeanwhileException::since($id);
        }
    }
}
