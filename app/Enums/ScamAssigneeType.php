<?php

namespace App\Enums;

use App\Traits\EnumSupport;

enum ScamAssigneeType: string
{
    use EnumSupport;

    case SALES = 'sales';
    case DRAFTING = 'drafting';
    case SERVICE = 'service';
    case SUB_ADMIN = 'sub_admin'; // feature removed; kept so old assignee records still load

    /**
     * Types a case can be assigned to today.
     *
     * @return array<int, string>
     */
    public static function assignable(): array
    {
        return [self::SALES->value, self::DRAFTING->value, self::SERVICE->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::SALES => 'Sales',
            self::DRAFTING => 'Drafting',
            self::SERVICE => 'Service',
            self::SUB_ADMIN => 'Sub Admin',
        };
    }

    public function statusType(): ?ScamStatusType
    {
        return match ($this) {
            self::SALES => ScamStatusType::SALES,
            self::DRAFTING => ScamStatusType::DRAFTING,
            self::SERVICE => ScamStatusType::SERVICE,
            self::SUB_ADMIN => null,
            default => null
        };
    }

    public function assignWhatsappTemplateName(): ?WatiTemplateName
    {
        return match ($this) {
            self::SALES => WatiTemplateName::SALES_CASE_ASSIGN_NOTIFICATION,
            self::DRAFTING => WatiTemplateName::DRAFTING_SCAM_ASSIGN_NOTIFICATION,
            default => null
        };
    }
}
