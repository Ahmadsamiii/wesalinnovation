<?php

namespace Tests\Feature\Templates;

use App\Mail\PortalMail;
use App\Models\Notice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

/**
 * كل بريد وإشعار بلا أي تعديل على القوالب يبقى حرفًا بحرف كما كان قبل «قوالب الرسائل».
 * البصمات مأخوذة من الكود السابق لها. من غيّر نصًا في ملفات اللغة عمدًا يعيد كتابتها:
 * UPDATE_MAIL_SNAPSHOTS=1 php artisan test --filter MailSnapshotTest
 */
class MailSnapshotTest extends TemplateTestCase
{
    private const FILE = 'tests/Fixtures/mail-snapshots.json';

    public function test_without_any_edit_every_mail_and_notice_is_what_it_was(): void
    {
        // الروابط فيها أرقام سجلات. sqlite يبدأها من 1 في كل اختبار، وMariaDB يواصل العدّ، فتتغير البصمة بلا تغيير في النص.
        // على MariaDB يُشغَّل هذا الاختبار وحده على قاعدة جديدة.
        DB::connection()->getDriverName() === 'sqlite' || getenv('MAIL_SNAPSHOT_FRESH_DB') || $this->markTestSkipped('The snapshot is taken on sqlite. On another database run it alone on a fresh one with MAIL_SNAPSHOT_FRESH_DB=1.');

        $taken = [];

        foreach (['ceo_approval', 'done'] as $step) {
            $contract = $this->reach($step);
            $this->realMail();

            foreach (array_keys($this->everyMail($contract)) as $name) {
                foreach (['ar', 'en'] as $locale) {
                    foreach (['m', 'f', 'x'] as $look) {
                        $taken["$step $name $locale $look"] = $this->print($this->everyMail($contract)[$name], $locale, $look);
                    }
                }
            }

            Mail::fake();
        }

        getenv('UPDATE_MAIL_SNAPSHOTS') && File::put(base_path(self::FILE), json_encode($taken, JSON_PRETTY_PRINT)."\n");
        $before = json_decode(File::get(base_path(self::FILE)), true);
        $this->assertSame(array_keys($before), array_keys($taken));
        $this->assertSame([], array_keys(array_diff_assoc($taken, $before)), 'These mails or notices changed.');
    }

    private function print(PortalMail $mail, string $locale, string $look): string
    {
        $user = $this->reader($mail->recipient ?? $this->ceo, $look);
        Notice::query()->delete();
        $sent = $this->deliver($mail->greet($user), $locale, $user);
        $notice = Notice::first()?->only(['kind', 'title', 'title_en', 'place', 'place_en', 'action', 'action_en', 'path']);
        $all = json_encode([
            $sent->getSubject(), $sent->getFrom()[0]->toString(), array_map(fn ($to) => $to->toString(), [...$sent->getCc(), ...$sent->getBcc(), ...$sent->getReplyTo()]),
            $sent->getHtmlBody(), $sent->getTextBody(), $notice,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // ما يتغير بالبيئة لا بالرسالة: توقيع الرابط وبصمة الصورة.
        return substr(hash('sha256', preg_replace(['/signature=[0-9a-f]+/', '/\?v=[0-9a-f]+/'], '', $all)), 0, 16);
    }
}
