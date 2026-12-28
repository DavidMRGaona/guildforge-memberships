<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Enums;

/** What became of correcting the day somebody left (memberships#154); the value is the key of its texts */
enum LeavingDayCorrectionOutcome: string
{
    case Corrected = 'corrected';

    /** As somebody else, only looking */
    case Impersonating = 'impersonating';

    case Gone = 'gone';

    /** Reactivated meanwhile, or never blocked: a member has no such day */
    case StillMember = 'still_member';

    /** To be restored first */
    case Deleted = 'deleted';

    /** It names nobody any more */
    case Anonymized = 'anonymized';

    /** Somebody else gave another day since it was read */
    case Changed = 'changed';

    case ToCome = 'to_come';

    case BeforeJoining = 'before_joining';

    /** The next nightly run may empty the record, and nobody accepted it */
    case RetentionOver = 'retention_over';

    case NotAllowed = 'not_allowed';
}
