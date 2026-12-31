<?php

namespace Tests\Feature\Templates;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Mail\PortalMail;
use App\Models\MessageText;
use App\Support\Notices\Notices;
use App\Support\Templates\Catalog;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Overrides;
use Illuminate\Support\Traits\Localizable;
use ReflectionClass;

class CatalogTest extends TemplateTestCase
{
    use Localizable;

    public function test_every_mail_the_portal_sends_is_registered(): void
    {
        $mails = $this->everyMail($this->reach('ceo_approval'));
        $classes = array_filter(array_map(
            fn (string $file): string => 'App\\Mail\\'.basename($file, '.php'), glob(app_path('Mail/*.php')),
        ), fn (string $class): bool => is_subclass_of($class, PortalMail::class) && ! (new ReflectionClass($class))->isAbstract());

        $this->assertEqualsCanonicalizing(array_values($classes), array_values(array_unique(array_map(get_class(...), $mails))));
        $this->assertEqualsCanonicalizing(Catalog::keys(MessageChannel::Mail), array_values(array_unique(array_map(fn (PortalMail $mail): ?string => $mail->template(), $mails))));
    }

    public function test_every_message_text_in_the_language_files_is_registered(): void
    {
        $keys = array_merge(
            preg_replace('/^/', 'contract.', array_keys(__('contract_mail.lines'))), preg_replace('/^/', 'contracts.', array_keys(__('contract_mail.grouped.about'))),
            preg_replace('/^/', 'project.', array_keys(__('projects.notify'))), preg_replace('/^/', 'project.', array_keys(__('projects.notify_body'))),
            preg_replace('/^/', 'engagement.', array_keys(__('engagement_mail.lines'))),
        );

        $this->assertSame([], array_values(array_diff($keys, Catalog::keys(MessageChannel::Mail), ['project.open'])));

        foreach (__('contract_mail.lines') as $key => $lines) {
            $original = Catalog::original(new MessageRef(MessageChannel::Mail, 'contract.'.$key, MessageVariant::ArabicMale));
            $this->assertCount(count($lines) - 1, explode("\n", $original['lines']), $key);
        }
    }

    public function test_only_messages_that_reach_the_notice_centre_have_a_notice(): void
    {
        $shown = array_filter($this->everyMail($this->reach('ceo_approval')), fn (PortalMail $mail): bool => $mail->notice() !== null);

        $this->assertEqualsCanonicalizing(Catalog::keys(MessageChannel::Notice), array_values(array_unique(array_map(fn (PortalMail $mail): ?string => $mail->noticeTemplate(), $shown))));
    }

    public function test_each_template_is_named_in_both_languages(): void
    {
        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (Catalog::keys(MessageChannel::Mail) as $template) {
                $about = Catalog::about($template);
                $this->assertNotContains('', [$about['name'], $about['when'], $about['recipient']]);
                $this->assertStringNotContainsString('message_templates.', $about['name'].$about['recipient'].__('message_templates.systems.'.$about['system']));
                $this->assertNotSame([], $about['audiences']);

                if ($locale === 'en') {
                    $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', json_encode($about, JSON_UNESCAPED_UNICODE));
                }
            }
        }
    }

    public function test_variables_have_distinct_names_inside_a_template(): void
    {
        foreach (MessageChannel::cases() as $channel) {
            foreach (Catalog::keys($channel) as $template) {
                foreach (MessageVariant::texts() as $variant) {
                    $names = Catalog::variables(new MessageRef($channel, $template, $variant));
                    $this->assertCount(count($names), array_unique(array_map(mb_strtolower(...), $names)), $template.' '.$variant->value);
                    $this->assertStringNotContainsString('message_templates', implode(' ', $names));
                }
            }
        }
    }

    /** نص الفهرس بمتغيراته يعطي الرسالة نفسها، فلا يتغير فيها شيء لم يعدله أحد. */
    public function test_publishing_the_original_text_unchanged_gives_the_same_message(): void
    {
        $contract = $this->reach('ceo_approval');
        $this->realMail();
        $readings = [];

        foreach (['before', 'after'] as $round) {
            foreach ($this->everyMail($contract) as $name => $mail) {
                foreach (MessageVariant::texts() as $variant) {
                    $mail->greet($this->reader($mail->recipient ?? $this->owner, $variant->look()));
                    $sent = $this->deliver($mail, $variant->locale());
                    $readings[$round][$name.' '.$variant->value] = [
                        $sent->getSubject(), preg_replace('/signature=\w+/', '', $sent->getHtmlBody()), $sent->getTextBody(),
                        $this->withLocale($variant->locale(), fn (): ?array => Notices::text($mail)),
                    ];
                }
            }

            $this->publishOriginals();
        }

        $changed = array_keys(array_filter($readings['before'], fn (array $reading, string $name): bool => $reading !== $readings['after'][$name], ARRAY_FILTER_USE_BOTH));
        $this->assertSame([], $changed);
    }

    private function publishOriginals(): void
    {
        foreach ([MessageChannel::Mail, MessageChannel::Notice] as $channel) {
            foreach (Catalog::keys($channel) as $template) {
                foreach (MessageVariant::texts() as $variant) {
                    $ref = new MessageRef($channel, $template, $variant);
                    MessageText::updateOrCreate($ref->toArray(), ['content' => Catalog::original($ref), 'version' => 1]);
                }
            }
        }

        Overrides::forget();
    }
}
