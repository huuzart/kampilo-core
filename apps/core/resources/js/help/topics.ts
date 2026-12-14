import type { HelpTopic } from '@kampilo/ui';

export const helpTopics: Record<string, HelpTopic> = {
    'organisation-app-access': {
        title: 'Centrale app-toegang',
        description:
            'Bepaal welke gebruikers en groepen een app binnen deze organisatie mogen openen.',
        steps: [
            'Kies de app waarvoor je toegang wilt beheren.',
            'Kies Gebruikers of Groepen en controleer de rechtstreekse toelating.',
            'Geef toegang of trek de rechtstreekse toekenning in.',
        ],
        access: 'Beheerrecht voor groepsrechten en recente MFA bij een wijziging.',
        limitations: [
            'Een groepslid kan toegang behouden via een andere geldige toekenning. Projectrollen wijs je toe bij het project. De rol zelf beheer je in Core.',
        ],
    },
};
