<?php

declare(strict_types=1);

namespace Modules\Memberships\Filament\Support;

use App\Filament\Pages\Settings\PrivacySettings;
use Filament\Actions\Action;
use Filament\Schemas\Components\Callout;
use Illuminate\Database\Eloquent\Builder;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;

/**
 * Above the list of members (memberships#145): it does not show everybody, so nobody takes a former
 * member's record for lost. Everybody reads what happens to those records; how many there are and how to
 * see them, only whoever may see them, and the way to the period, only whoever may change it.
 */
final readonly class FormerMembersNotice
{
    private const string TEXTS = 'memberships::memberships.former_members.';

    public function __construct(
        private FormerMemberTexts $texts,
    ) {}

    /** @param  bool  $shown  whether the list is showing blocked records now */
    public function callout(bool $shown): Callout
    {
        $sees = MemberResource::seesBlocked();
        $shown = $shown && $sees;
        $count = $sees ? $this->count() : 0;

        return Callout::make(__(self::TEXTS.($shown ? 'shown' : 'hidden').'.heading'))
            ->description(implode(' ', [
                __(self::TEXTS.($shown ? 'shown' : 'hidden').'.description'),
                $sees ? trans_choice(self::TEXTS.'count', $count, ['count' => $count]) : __(self::TEXTS.'ask'),
                $this->texts->howLong(),
            ]))
            ->info()
            ->actions([
                // Links, so they also work while only looking as somebody else
                Action::make('toggleFormerMembers')
                    ->label(__(self::TEXTS.($shown ? 'hide' : 'show')))
                    ->color('gray')
                    ->button()
                    ->url(MemberResource::getUrl('index', $shown ? [] : ['filters' => [MemberResource::BLOCKED_FILTER => ['value' => MemberResource::BLOCKED_ONLY]]]))
                    ->visible($shown || $count > 0),
                Action::make('openPrivacy')
                    ->label(__(self::TEXTS.'privacy'))
                    ->link()
                    ->url(static fn (): string => PrivacySettings::getUrl())
                    ->visible(PrivacySettings::canAccess()),
            ]);
    }

    /** As many as the list shows with its filter */
    private function count(): int
    {
        return MemberModel::everyRecord()
            ->tap(static fn (Builder $query) => WithoutBlockedMembers::only($query->getQuery()))
            ->count();
    }
}
