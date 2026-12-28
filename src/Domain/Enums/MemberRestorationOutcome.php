<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Enums;

/** What became of asking to restore a deleted record (memberships#161); the value is the key of its texts */
enum MemberRestorationOutcome: string
{
    case Restored = 'restored';

    /** As somebody else, only looking */
    case Impersonating = 'impersonating';

    case Gone = 'gone';

    /** Emptied meanwhile, by somebody or because its period was over: it names nobody any more */
    case Anonymized = 'anonymized';

    /** Somebody else restored it first, or it was never deleted: whoever left without being deleted is blocked too */
    case NotDeleted = 'not_deleted';

    case NotAllowed = 'not_allowed';
}
