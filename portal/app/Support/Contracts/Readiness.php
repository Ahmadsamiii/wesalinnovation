<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractVersion;

/** ما يلزم قبل أن تخرج المسودة ممن يصوغها. */
class Readiness
{
    public static function check(Contract $contract, ContractVersion $version): void
    {
        if (Notes::open($contract)->exists()) {
            throw new ContractRefused('notes_open');
        }

        if (PartyData::changes($contract, $version) !== []) {
            throw new ContractRefused('party_changed');
        }

        self::refuse('party_text', PartyData::mismatched($version));
        self::refuse('blanks', Document::blanks($version->document));
        self::refuse('foreign', Document::foreign($version->document));
        self::refuse('undrawable', Document::undrawable($version->document));

        if (! Document::datable($version->document)) {
            throw new ContractRefused('undated');
        }
    }

    /**
     * ما يحتاج إلى تحديث من بيانات الجهة، أو لا شيء.
     *
     * @return array{changes: list<array<string, ?string>>, parts: list<string>, written: list<array<string, ?string>>}|null
     */
    public static function party(Contract $contract, ContractVersion $version): ?array
    {
        $party = ['changes' => PartyData::changes($contract, $version), 'parts' => PartyData::mismatched($version)];

        return $party === ['changes' => [], 'parts' => []] ? null : $party + ['written' => PartyData::written($contract, $version)];
    }

    /**
     * @param  list<string>  $parts
     */
    private static function refuse(string $reason, array $parts): void
    {
        if ($parts !== []) {
            throw new ContractRefused($reason, ['parts' => implode(__('contracts.server.place.separator'), $parts)]);
        }
    }
}
