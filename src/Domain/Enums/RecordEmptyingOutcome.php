<?php

declare(strict_types=1);

namespace Modules\Memberships\Domain\Enums;

/** What became of asking to empty the record of a former member (memberships#145); the value is the key of its texts */
enum RecordEmptyingOutcome: string
{
    case Emptied = 'emptied';

    /** Nobody empties a record as somebody else, in either mode */
    case Impersonating = 'impersonating';

    case Gone = 'gone';

    /** Reactivated or restored meanwhile: never the record of a member */
    case StillMember = 'still_member';

    case AlreadyEmpty = 'already_empty';

    /** With a membership, active or waiting, that has not ended */
    case UnfinishedMembership = 'unfinished_membership';
}
