<?php

namespace Tests\Feature\Contracts;

use App\Enums\AuditAction;
use App\Enums\Gender;
use App\Enums\PortalSystem;
use App\Mail\ContractMail;
use App\Models\AccountLink;
use App\Models\AuditLog;
use App\Models\RoleAssignment;
use App\Support\Audit;
use App\Support\Contracts\ContractMails;
use App\Support\Roles\RoleHolders;

/** المدير التنفيذي قبل تفعيل حسابه وبعده، ومن يعتمد عنه. */
class InvitedCeoTest extends ContractTestCase
{
    /** كل رسالة فيها رابط، وتبقى روابط ما قبلها صالحة حتى يُستعمل واحد منها. */
    public function test_every_mail_to_an_invited_ceo_keeps_the_links_before_it(): void
    {
        $this->invited($this->ceo);
        $contract = $this->reach('ceo_approval');
        [$first, $second] = [ContractMails::activation($this->ceo), ContractMails::activation($this->ceo)];
        auth()->logout();

        $this->get($first)->assertOk()->assertSee('name="password"', false);
        $this->get($second)->assertOk()->assertSee('name="password"', false);
        $this->assertGreaterThanOrEqual(2, AuditLog::where(['user_id' => $this->ceo->id, 'action' => AuditAction::Invited])->count());

        $this->post($first, $this->activation())->assertSessionHasNoErrors();
        $this->assertTrue($this->ceo->fresh()->isActive());
        $this->assertSame(0, AccountLink::where('user_id', $this->ceo->id)->whereNull('used_at')->count());
        $this->assertSame('ceo_approval', $contract->fresh()->step);
    }

    /** الصفة لصاحب المنصب وحده: مدير النظام أو البديل يعتمد ولا يخاطَب كمدير تنفيذي. */
    public function test_only_the_holder_is_addressed_as_ceo(): void
    {
        $contract = $this->reach('ceo_approval');
        $this->ceo->update(['gender' => Gender::Female]);
        $admin = $this->admin();
        $admin->update(['gender' => Gender::Male]);

        foreach (['ceo_approval', 'r_ceo_approval'] as $key) {
            $this->assertStringContainsString('يلزم اعتمادك كمديرة تنفيذية.', $this->words(ContractMails::mail($contract, $key, $this->ceo)), $key);
            $this->assertStringContainsString('يلزم اعتمادك. وبعد', $this->words(ContractMails::mail($contract, $key, $admin)), $key);
            $this->assertStringContainsString('Your approval is needed.', $this->words(ContractMails::mail($contract, $key, $admin)->locale('en')), $key);
        }
    }

    public function test_an_invited_ceo_is_waited_for_at_the_signature(): void
    {
        $contract = $this->reach('ceo_sign');
        $this->invited($this->ceo);
        $this->assertTrue(RoleHolders::invited(PortalSystem::Management, 'ceo')->contains($this->ceo));
        $this->assertNull(ContractMails::stopped($contract->fresh()));
        $this->assertNotNull(ContractMails::mail($contract, 'ceo_sign', $this->ceo->fresh())->activation);
    }

    /** البريد الشخصي قد يكون لغير صاحب الدعوة، فلا تبقى له روابط بلا نهاية، ولا لمدير النظام رابط. */
    public function test_an_old_invitation_and_an_admin_get_the_mail_without_a_link(): void
    {
        $contract = $this->reach('ceo_approval');
        $this->invited($this->ceo);
        $role = RoleAssignment::create(['user_id' => $this->ceo->id, 'system' => PortalSystem::Admin, 'role' => 'system_admin']);
        $this->assertNull(ContractMails::mail($contract, 'ceo_approval', $this->ceo)->activation);

        $role->delete();
        $this->assertNotNull(ContractMails::mail($contract, 'ceo_approval', $this->ceo)->activation);
        $this->travel(11)->days();
        $this->assertNull(ContractMails::mail($contract, 'ceo_approval', $this->ceo)->activation);
    }

    /** قد يكون الإيقاف لأن بريدها الشخصي خطأ، فلا يصله رابط إلا بدعوة جديدة. */
    public function test_an_account_suspended_after_its_invitation_needs_a_new_one(): void
    {
        $contract = $this->reach('ceo_approval');
        $this->invited($this->ceo);
        Audit::record(AuditAction::AccountSuspended, $this->ceo, meta: ['by' => $this->pm->id]);
        $this->assertNull(ContractMails::mail($contract, 'ceo_approval', $this->ceo)->activation);

        $this->invited($this->ceo);
        $this->assertNotNull(ContractMails::mail($contract, 'ceo_approval', $this->ceo)->activation);
    }

    private function words(ContractMail $mail): string
    {
        return html_entity_decode(strip_tags($mail->render()), ENT_QUOTES);
    }
}
