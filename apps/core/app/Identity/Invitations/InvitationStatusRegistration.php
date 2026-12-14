<?php

namespace App\Identity\Invitations;

use Illuminate\Support\Facades\DB;
use Kampilo\Contracts\Authorization;
use Kampilo\Contracts\ExecutionContext;
use Kampilo\Contracts\NotificationDefinition;
use Kampilo\Contracts\NotificationRegistry;

final class InvitationStatusRegistration
{
    public static function register(NotificationRegistry $registry): void
    {
        $registry->register(new NotificationDefinition(
            type: 'core.identity.invitation', appId: 'core', category: 'identity',
            title: 'Uitnodiging gewijzigd', message: 'Een uitnodiging voor deze organisatie is geregistreerd of gewijzigd.',
            permission: 'core.invitations.manage',
            resourceVisible: static fn (ExecutionContext $context, string $resourceId): bool => app(Authorization::class)->allows($context, 'core', 'core.invitations.manage')
                && DB::table('organisation_invitations')->where('organisation_id', $context->organisationId)->where('id', $resourceId)->exists(),
            resourceUrl: static fn (ExecutionContext $context, string $resourceId): string => '/organisations/'.$context->organisationId.'/invitations',
        ));
    }
}
