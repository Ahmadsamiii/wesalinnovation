<?php

namespace Tests\Feature\Templates;

use App\Enums\DutyKind;
use App\Enums\DutyOwner;
use App\Mail\DutyMail;
use App\Mail\PortalMail;
use App\Models\DutyOccurrence;
use App\Models\DutyRule;

/**
 * رسائل الالتزامات النظامية، من مواعيد مخترعة لا تُحفظ، وبتواريخ ثابتة بالنسبة ليوم الاختبار (3 يناير 2027)،
 * فتثبت أعداد الأيام في نصوصها. في صنف يملك $pm و$ceo.
 */
trait DutyMailSet
{
    /**
     * @return array<string, PortalMail>
     */
    protected function dutyMails(): array
    {
        $rule = (new DutyRule)->forceFill([
            'name' => 'الإقرار الزكوي', 'name_en' => 'Zakat return', 'authority' => 'هيئة الزكاة والضريبة والجمارك', 'authority_en' => 'Zakat, Tax and Customs Authority',
            'owner' => DutyOwner::Accountant, 'kind' => DutyKind::Finance,
        ]);
        $duty = fn (int $id, string $due): DutyOccurrence => (new DutyOccurrence)->forceFill(['id' => $id, 'period' => '2026', 'due_on' => $due])->setRelation('rule', $rule);

        return [
            'duty.before' => (new DutyMail($duty(901, '2027-01-10'), 'before', 'd7'))->greet($this->pm),
            'duty.last' => (new DutyMail($duty(902, '2027-01-04'), 'last', 'd1'))->greet($this->pm),
            'duty.late' => (new DutyMail($duty(903, '2026-12-31'), 'late', 'late'))->greet($this->pm),
            'duty.late_ceo' => (new DutyMail($duty(903, '2026-12-31'), 'late_ceo', 'late'))->greet($this->ceo),
        ];
    }
}
