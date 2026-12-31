<?php

namespace Tests\Feature\Engagements;

use App\Models\DocumentVerification;
use App\Support\Engagements\EngagementFiles;
use App\Support\Engagements\EngagementFlow;

/** رمز التحقق في عقد الخدمات: المسودة لا رقم لها، والموقّعة تحمل رقمها وتاريخها. */
class EngagementVerificationTest extends EngagementTestCase
{
    public function test_the_draft_and_the_signed_copy_share_one_code(): void
    {
        $engagement = $this->newEngagement();
        app(EngagementFiles::class)->preview($engagement);
        $draftCode = DocumentVerification::codeFor($engagement);

        $this->assertSame($draftCode, DocumentVerification::codeFor($this->reached('done', $engagement)));
        $this->assertSame(1, DocumentVerification::count());
    }

    public function test_the_page_shows_the_state_of_the_contract(): void
    {
        $engagement = $this->newEngagement();
        $code = DocumentVerification::codeFor($engagement);

        $this->get(route('verify', $code))->assertOk()->assertSee(__('verify.state.draft'))->assertSee(__('verify.kind.engagement'));

        $done = $this->reached('done', $engagement);
        $this->get(route('verify', $code))->assertOk()->assertSee(__('verify.state.signed'))->assertSee($done->number);
    }

    public function test_a_cancelled_contract_is_not_called_a_draft(): void
    {
        $engagement = $this->reached('person');
        $code = DocumentVerification::codeFor($engagement);
        EngagementFlow::cancel($engagement, $this->pm, ['step' => 'person'], 'تغيرت الحاجة');

        $this->get(route('verify', $code))->assertOk()->assertSee(__('verify.state.cancelled'))->assertDontSee(__('verify.about.draft'));
    }
}
