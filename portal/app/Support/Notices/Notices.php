<?php

namespace App\Support\Notices;

use App\Enums\MessageChannel;
use App\Enums\UserStatus;
use App\Mail\PortalMail;
use App\Models\Notice;
use App\Models\Project;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\ProjectAccess;
use App\Support\Templates\MessageScope;
use App\Support\Templates\Switches;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;
use Throwable;

/** مركز الإشعارات: كل ما ترسله البوابة بالبريد عن العمل يظهر فيه أيضًا، وصل البريد أم لا. */
class Notices
{
    use Localizable;

    /** ما يظهر في قائمة الجرس، والباقي في الصفحة. */
    private const LATEST = 5;

    /** لا يرمي: تعذّر الإشعار لا يمنع البريد، ونص الخطأ قد يحمل أسماء فلا يُكتب في السجل. */
    public static function keep(Mailable $mail, ?int $userId): void
    {
        if ($userId === null || ! $mail instanceof PortalMail) {
            return;
        }

        try {
            (new self)->write($mail, $userId);
        } catch (Throwable $error) {
            Log::warning('Notice failed', ['user' => $userId, 'mail' => $mail::class, 'error' => $error::class]);
        }
    }

    /**
     * @return Builder<Notice>
     */
    public static function of(User $user): Builder
    {
        return Notice::where('user_id', $user->id);
    }

    public static function unread(User $user): int
    {
        return self::of($user)->whereNull('read_at')->count();
    }

    /**
     * @return Collection<int, Notice>
     */
    public static function latest(User $user): Collection
    {
        return self::of($user)->orderByDesc('id')->limit(self::LATEST)->get();
    }

    /** من خرج من المشروع لا تبقى عنده أخباره. */
    public static function forget(int $userId, int $projectId): void
    {
        Notice::where('user_id', $userId)->where('project_id', $projectId)->delete();
    }

    /** من تغيّر دوره لا يبقى عنده إشعار عن مشروع لم يعد يصل إليه ولا إلى عقده. */
    public static function trim(User $user): void
    {
        $projects = Project::with('contract')->whereIn('id', self::of($user)->whereNotNull('project_id')->distinct()->pluck('project_id'))->get();

        foreach ($projects as $project) {
            $contract = $project->contract;
            $open = ProjectAccess::views($user, $project)
                || ($contract !== null && ContractAccess::capacities($user, $contract) !== []);

            if (! $open) {
                self::forget($user->id, $project->id);
            }
        }
    }

    /** مرة كل يوم: ما مضت مدته، وما بقي عند من انتهى وصوله من طريق آخر، كبديل تغيّر. */
    public static function prune(): void
    {
        Notice::where('created_at', '<', now()->subDays(config('portal.notice_days')))->delete();
        User::whereIn('id', Notice::whereNotNull('project_id')->distinct()->pluck('user_id'))->where('status', UserStatus::Active)
            ->get()->each(self::trim(...));
    }

    /**
     * نص الإشعار بلغة الصفحة، بعد تعديله في «قوالب الرسائل».
     *
     * @return array{kind: string, project: ?int, title: string, place: ?string, action: string, path: string, once: ?string}|null
     */
    public static function text(PortalMail $mail): ?array
    {
        return MessageScope::run($mail, MessageChannel::Notice, function () use ($mail): ?array {
            $notice = $mail->notice();

            return $notice === null ? null : MessageScope::current()->placed(['title' => rtrim($notice['title'], '.')] + $notice);
        });
    }

    private function write(PortalMail $mail, int $userId): void
    {
        $arabic = $this->withLocale('ar', fn (): ?array => self::text($mail));

        if ($arabic === null || ! Switches::sends(MessageChannel::Notice, $mail->noticeTemplate())) {
            return;
        }

        $english = $this->withLocale('en', fn (): array => self::text($mail));

        // الرسالة قد تُعاد حتى تصل، والحدث واحد: القيد الفريد يمنع تكراره.
        Notice::insertOrIgnore([
            'user_id' => $userId,
            'project_id' => $arabic['project'],
            'kind' => $arabic['kind'],
            'title' => $arabic['title'],
            'title_en' => $english['title'],
            'place' => $arabic['place'],
            'place_en' => $english['place'],
            'action' => $arabic['action'],
            'action_en' => $english['action'],
            'path' => $arabic['path'],
            'once' => $arabic['once'],
            'created_at' => now(),
        ]);
    }
}
