<?php

namespace Tests\Feature\Engagements;

use App\Mail\ManagerNoticeMail;
use App\Models\OfferApproval;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Intake\IntakeTestCase;

/** اعتماد عرض ببريد مقدم خدمة: يُنشأ المشروع، ولا يملكه، ويعرف مديره السبب. */
class ProviderApprovalTest extends IntakeTestCase
{
    public function test_an_approval_with_a_provider_address_creates_the_project_without_an_owner(): void
    {
        Mail::fake();
        $provider = User::factory()->create(['kind' => 'provider', 'email' => 'dev@provider.example', 'personal_email' => null]);

        $this->deliver($this->payload(['approver' => ['email' => 'dev@provider.example']]))->assertCreated();

        $this->assertSame([1, 0, 'provider_account'], [Project::count(), ProjectMember::count(), OfferApproval::sole()->outcome]);
        $this->assertSame('provider', $provider->refresh()->kind->value);
        Mail::assertSent(ManagerNoticeMail::class, 1);
        Mail::assertSent(ManagerNoticeMail::class, fn (ManagerNoticeMail $mail): bool => $mail->hasTo('manager.inbox@example.com'));
        Mail::assertNotSent(ManagerNoticeMail::class, fn (ManagerNoticeMail $mail): bool => $mail->hasTo('dev@provider.example'));

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertStringContainsString(__('projects.notice.why.provider_account'), html_entity_decode((new ManagerNoticeMail(OfferApproval::sole(), 'provider_account'))->render()));
        }
    }

    public function test_a_provider_cannot_be_the_project_manager_of_an_offer(): void
    {
        $this->manager->forceFill(['kind' => 'provider'])->save();

        $this->deliver($this->payload());

        $this->assertSame(0, Project::count());
    }
}
