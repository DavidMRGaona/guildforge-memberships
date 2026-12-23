<?php

declare(strict_types=1);

namespace Modules\Memberships\Console\Commands;

use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRetention;
use Throwable;

/**
 * Once a day, anonymizes the records of those who left longer ago than the site keeps former members
 * (memberships#122). With no readable period it does nothing and fails: erasing is not undone. With the
 * period switched off it does nothing either, and that is no failure (memberships#145). One that fails is
 * tried again the next day and does not stop the rest. The log has numbers and ids only.
 */
final class AnonymizeFormerMembers extends Command
{
    private const int BATCH = 200;

    /** @var string */
    protected $signature = 'memberships:anonymize-former-members';

    /** @var string */
    protected $description = 'Anonymize the records of former members once their retention period is over';

    public function handle(FormerMemberRetention $retention, FormerMemberAnonymizer $anonymizer): int
    {
        try {
            $lastDay = $retention->lastDayToCheck()?->format('Y-m-d');
        } catch (RetentionPolicyUnavailableException) {
            $this->components->warn('The retention period cannot be read: nothing was anonymized.');

            return self::FAILURE;
        }

        if ($lastDay === null) {
            $this->components->info('The retention period is switched off: former members are kept.');

            return self::SUCCESS;
        }

        $anonymized = 0;
        $failed = 0;

        MemberModel::everyRecord()
            ->tap(static fn (Builder $query) => WithoutBlockedMembers::only($query->getQuery()))
            ->whereNull('anonymized_at')
            // Without the day, the record itself says since when
            ->where(static fn (Builder $query): Builder => $query->whereNull('left_on')->orWhereDate('left_on', '<=', $lastDay))
            ->select('id')
            ->chunkById(self::BATCH, function (Collection $members) use ($retention, $anonymizer, &$anonymized, &$failed): void {
                foreach ($members as $member) {
                    try {
                        $anonymized += (int) $anonymizer->anonymizeIfOver($member->id, $retention);
                    } catch (Throwable $exception) {
                        // Its message may hold what the record says
                        Log::error('Memberships: a former member could not be anonymized', ['member_id' => $member->id, 'exception' => $exception::class]);
                        $failed++;
                    }
                }
            });

        if ($anonymized > 0) {
            Log::info('Memberships: former members anonymized', ['anonymized' => $anonymized]);
        }

        $this->components->info("Former members anonymized: {$anonymized}. Failed: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
