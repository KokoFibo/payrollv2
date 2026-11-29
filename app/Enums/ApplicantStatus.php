<?php

namespace App\Enums;

enum ApplicantStatus: string
{
    case Applied = 'applied';
    case Communicating = 'communicating';
    case Psychotest = 'psychotest';
    case Interview = 'interview';
    case Rejected = 'rejected';
    case Reserve = 'reserve';
    case Onboarding = 'onboarding';
    case Accepted = 'accepted';

    public function label(): string
    {
        return match ($this) {
            self::Applied => 'Melamar',
            self::Communicating => 'Sedang Komunikasi',
            self::Psychotest => 'Psikotes',
            self::Interview => 'Interview',
            self::Rejected => 'Ditolak',
            self::Reserve => 'Cadangan',
            self::Onboarding => 'Onboarding',
            self::Accepted => 'Diterima',
        };
    }

    public function severity(): string
    {
        return match ($this) {
            self::Applied => 'info',
            self::Communicating, self::Psychotest, self::Interview => 'warn',
            self::Rejected => 'danger',
            self::Reserve, self::Onboarding => 'secondary',
            self::Accepted => 'success',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }
}
