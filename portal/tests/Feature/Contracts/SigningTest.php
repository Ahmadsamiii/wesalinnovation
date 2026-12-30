<?php

namespace Tests\Feature\Contracts;

use App\Enums\AuditAction;
use App\Enums\MemberRole;
use App\Enums\UserStatus;
use App\Mail\ContractMail;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use App\Mail\SignCodeMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Contracts\Flow;
use App\Support\EmailCode;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** الموقّع ورمزه وختم الشركة، وإعادة العقد من التوقيع لتصحيح المفوّض. */
class SigningTest extends ContractTestCase
{
    public function test_a_wrong_signatory_is_corrected_before_any_signature(): void
    {
        $this->reach('client_sign');
        $wrong = $this->signer();
        $this->on($wrong)->get($this->to('sign'))->assertOk();
        $this->on($this->pm)->get($this->to('show'))->assertViewHas('canReopen', true);
        $this->on($this->pm)->post($this->to('sign.return'), ['step' => 'client_sign'])->assertSessionHasErrors('note');
        Mail::fake();
        $this->on($this->pm)->post($this->to('sign.return'), ['step' => 'client_sign', 'note' => 'المفوّض تغيّر'])->assertSessionHas('notice');
        $this->get(route('home'));

        $this->assertSame(['details', null], [$this->contract()->step, $this->contract()->signatory_id]);
        $this->assertSame(['returned '.$this->owner->email], Mail::sent(ContractMail::class)->map(fn (ContractMail $mail): string => $mail->key.' '.$mail->recipient->email)->all());
        $this->on($wrong)->get($this->to('show'))->assertNotFound();
        $this->on($this->owner)->get($this->to('show'))->assertViewHas('returnedNote', 'المفوّض تغيّر');
        $this->assertSame('المفوّض تغيّر', $this->project->events()->where('type', 'contract_signing_returned')->sole()->meta['reason']);

        $this->post($this->to('details'), $this->details(['signatory_email' => 'right@example.sa', 'signatory_name' => 'نورة الجديدة']))->assertSessionHasNoErrors();
        $this->reach('drafting');
        $this->on($this->lawyer)->post($this->to('draft.party'), ['step' => 'drafting']);
        $this->assertSame('right@example.sa', $this->reach('client_sign')->signatory->email);
    }

    /** من أُعيد العقد لأنه ليس المفوّض لا يطلب لنفسه رابطًا يحيي دعوته. */
    public function test_a_released_signatory_cannot_renew_the_invitation(): void
    {
        $this->reach('client_sign');
        $wrong = User::where('email', 'signer@example.sa')->sole();
        $wrong->forceFill(['status' => UserStatus::Invited, 'activated_at' => null])->save();
        $asks = function () use ($wrong): int {
            Mail::fake();
            auth()->logout();
            $this->post(route('activate.resend'), ['email' => $wrong->email])->assertSessionHas('notice');
            $this->get(route('login'));

            return Mail::sent(InvitationMail::class)->count();
        };

        $this->assertSame(1, $asks());
        $this->on($this->pm)->post($this->to('sign.return'), ['step' => 'client_sign', 'note' => 'المفوّض تغيّر'])->assertSessionHas('notice');
        $this->assertSame(0, $asks());
    }

    public function test_the_same_signatory_may_come_back_and_the_log_says_so(): void
    {
        $this->reach('client_sign');
        $this->on($this->admin())->post($this->to('sign.return'), ['step' => 'client_sign', 'note' => 'الصفة'])->assertSessionHas('notice');
        $this->on($this->owner)->post($this->to('details'), $this->details(['signatory_title' => 'الأمين العام']))->assertSessionHasNoErrors();
        $this->reach('drafting');
        $this->on($this->lawyer)->post($this->to('draft.party'), ['step' => 'drafting']);
        $this->reach('client_sign');
        $signer = $this->signer();
        $this->on($signer)->get($this->to('sign'))->assertOk();
        $this->assertSame(1, $this->project->events()->where('type', 'member_restored')->count());
        $this->assertSame(1, AuditLog::where(['action' => AuditAction::MemberRestored, 'user_id' => $signer->id])->count());
    }

    public function test_a_member_who_was_there_before_keeps_the_access(): void
    {
        $this->on($this->owner)->post($this->to('details'), $this->details(['same_person' => '1']));
        $this->reach('client_sign');
        $this->on($this->pm)->post($this->to('sign.return'), ['step' => 'client_sign', 'note' => 'المفوّض تغيّر'])->assertSessionHas('notice');
        $this->on($this->owner)->get($this->to('show'))->assertOk()->assertViewIs('contracts.details-form');

        $viewer = $this->client('viewer@example.sa');
        $this->project->members()->create(['user_id' => $viewer->id, 'role' => MemberRole::Viewer, 'invited_by' => $this->owner->id]);
        $this->on($this->owner)->post($this->to('details'), $this->details(['signatory_email' => 'viewer@example.sa']))->assertSessionHasNoErrors();
        $this->reach('drafting');
        $this->on($this->lawyer)->post($this->to('draft.party'), ['step' => 'drafting']);
        $this->reach('client_sign');
        $this->on($this->pm)->post($this->to('sign.return'), ['step' => 'client_sign', 'note' => 'المفوّض تغيّر'])->assertSessionHas('notice');
        $this->on($viewer)->get($this->to('show'))->assertOk();
    }

    public function test_the_return_belongs_to_the_manager_and_stops_at_the_first_signature(): void
    {
        $this->reach('client_sign');
        $data = ['step' => 'client_sign', 'note' => 'سبب'];

        foreach ([$this->lawyer, $this->ceo, $this->owner, $this->signer()] as $user) {
            $this->on($user)->post($this->to('sign.return'), $data)->assertForbidden();
        }

        $this->on($this->lawyer)->get($this->to('show'))->assertViewHas('canReopen', false);
        $this->on($this->client('stranger@example.sa'))->post($this->to('sign.return'), $data)->assertNotFound();
        $this->reach('ceo_sign');

        foreach (['client_sign', 'ceo_sign'] as $step) {
            $this->on($this->pm)->post($this->to('sign.return'), ['step' => $step] + $data)->assertSessionHas('error', __('contracts.server.stale'));
        }

        $this->assertSame('ceo_sign', $this->contract()->step);
    }

    public function test_the_company_signs_under_the_name_printed_in_the_contract(): void
    {
        $contract = $this->reach('done');
        $signature = $contract->signatureOf('company');
        $official = config('company.ar.ceo');
        $this->assertSame([$official['name'], $official['title'], $this->ceo->id], [$signature->name, $signature->title, $signature->user_id]);
        $this->assertNotSame($official['name'], $this->ceo->name);
    }

    public function test_the_code_mail_says_what_it_signs(): void
    {
        $this->reach('client_sign');
        $signer = $this->signer();
        $this->drawn($signer)->assertRedirect($this->to('code'));
        $mail = Mail::sent(SignCodeMail::class)->sole();
        $this->assertSame('رمز توقيع عقد منصة تجريبية', $mail->envelope()->subject);
        $mail->assertSeeInHtml('يتم توقيع عقد منصة تجريبية')->assertSeeInHtml($mail->code);
        app()->setLocale('en');
        $html = strip_tags(preg_replace('~<style.*?</style>~s', '', (new SignCodeMail('123456', $this->contract()))->render()));
        $this->assertStringContainsString('signs the contract for Sample platform', $html);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $html);
    }

    public function test_a_login_code_does_not_sign_a_contract(): void
    {
        $this->reach('client_sign');
        $signer = $this->signer();
        $this->on($signer);
        $this->startSession();
        EmailCode::send($signer);
        $code = Mail::sent(LoginCodeMail::class)->last()->code;
        $this->assertFalse(EmailCode::check($signer, $code, 'contract.'.$this->contract()->id));
        $this->assertTrue(EmailCode::check($signer, $code));
    }

    public function test_a_signature_is_tried_more_than_once_when_two_meet(): void
    {
        $contract = $this->reach('client_sign');
        DB::shouldReceive('transaction')->once()->withArgs(fn (Closure $do, int $attempts): bool => $attempts === 5)->andReturnUsing(fn (Closure $do) => $do());
        Flow::run($contract, ['client_sign', 'ceo_sign'], 'client_sign', fn () => null);
    }

    public function test_a_missing_seal_is_noted_and_does_not_stop_the_signing(): void
    {
        config(['contracts.seal' => '/nowhere/seal.png']);
        $this->reach('ceo_sign');
        Log::spy();
        $this->sign($this->ceo);
        $this->assertSame('done', $this->contract()->step);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $text, array $with): bool => $text === 'Contract seal is missing' && $with === ['contract' => $this->contract()->id])->once();
    }
}
