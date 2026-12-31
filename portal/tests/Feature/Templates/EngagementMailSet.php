<?php

namespace Tests\Feature\Templates;

use App\Mail\EngagementCodeMail;
use App\Mail\EngagementMail;
use App\Mail\InvitationMail;
use App\Mail\PortalMail;
use App\Models\Engagement;
use App\Models\User;
use App\Support\Engagements\EngagementFlow;
use Tests\Feature\Engagements\BuildsEngagements;

/**
 * رسائل عقود مقدمي الخدمات كلها، من عقود حقيقية في حالاتها: بدعم وبلا دعم، وبحساب مفعّل وغير مفعّل،
 * ومعاد بملاحظة، ونافذ. تُبنى مرة واحدة في الاختبار، وبترتيب ثابت فتثبت أرقام عقودها في الروابط.
 * في صنف يملك $project و$pm و$lawyer و$ceo.
 */
trait EngagementMailSet
{
    use BuildsEngagements;

    /** @var array{support: Engagement, invited: Engagement, returned: Engagement, done: Engagement, delivered: Engagement, admin: User}|null */
    private ?array $made = null;

    /**
     * @return array<string, PortalMail>
     */
    protected function engagementMails(string $link): array
    {
        $made = $this->made ??= $this->makeEngagements();
        $mail = fn (string $name, string $key, User $to, ?string $activation = null): EngagementMail => (new EngagementMail($made[$name], $key, EngagementMail::page($made[$name]), $activation))->greet($to);
        $person = fn (string $name): User => $made[$name]->user;
        $mails = [];

        foreach ([
            'legal' => ['support', $this->lawyer], 'r_legal' => ['support', $this->lawyer], 'ceo' => ['support', $this->ceo], 'r_ceo' => ['support', $this->ceo],
            'vacant' => ['support', $made['admin']], 'returned' => ['returned', $this->pm], 'r_draft' => ['returned', $this->pm], 'late' => ['support', $this->pm],
            'signed' => ['done', $this->pm], 'ending' => ['done', $this->pm], 'signed_delivery' => ['delivered', $this->pm], 'ending_delivery' => ['delivered', $this->pm],
        ] as $key => [$name, $to]) {
            $mails['engagement.'.$key] = $mail($name, str_replace('_delivery', '', $key), $to);
        }

        foreach (['sign' => 'support', 'r_sign' => 'support', 'cancelled' => 'support', 'copy' => 'done', 'ending_person' => 'done', 'extended' => 'done', 'ended' => 'done'] as $key => $name) {
            $mails['engagement.'.$key] = $mail($name, $key, $person($name));
        }

        return $mails + [
            'engagement.sign.activation' => $mail('invited', 'sign', $person('invited'), $link),
            'engagement_code' => (new EngagementCodeMail('123456', $made['support']))->greet($person('support')),
            'invite.provider' => new InvitationMail($person('invited'), $link),
        ];
    }

    /**
     * @return array{support: Engagement, invited: Engagement, returned: Engagement, done: Engagement, delivered: Engagement, admin: User}
     */
    private function makeEngagements(): array
    {
        $at = fn (string $name, array $changes = []): array => $changes + ['email' => $name.'@provider.example'];
        $support = $this->reached('person', $this->newEngagement($at('sami', $this->support())));
        $this->person('sami@provider.example');
        // حسابه لم يُفعّل بعد: رسالته تحمل رابط التفعيل.
        $invited = $this->reached('person', $this->newEngagement($at('rana')));
        $returned = EngagementFlow::return($this->reached('ceo', $this->newEngagement($at('omar'))), $this->ceo, [], 'المواعيد قصيرة');

        return [
            'support' => $support->fresh(), 'invited' => $invited->fresh(), 'returned' => $returned->fresh(),
            'done' => $this->reached('done', $this->newEngagement($at('dana', $this->support()))),
            'delivered' => $this->reached('done', $this->newEngagement($at('eyad'))),
            'admin' => User::firstWhere('email', 'admin@wesalinnovation.sa') ?? $this->admin(),
        ];
    }
}
