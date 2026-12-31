<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Http\Controllers\Controller;
use App\Models\MessageChange;
use App\Support\Templates\Catalog;
use App\Support\Templates\Drafts;
use App\Support\Templates\EditorInput;
use App\Support\Templates\EditorPage;
use App\Support\Templates\History;
use App\Support\Templates\MessageRef;
use App\Support\Templates\Preview;
use App\Support\Templates\Publisher;
use App\Support\Templates\PublishRefused;
use App\Support\Templates\TestMail;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** صفحة الرسالة الواحدة والقالب العام: المسودة، والمعاينة، والتجربة، والنشر، وسجل التعديلات. */
class TemplateController extends Controller
{
    public function general(Request $request, ?MessageVariant $variant = null): View
    {
        return $this->page($request, MessageChannel::Mail, Catalog::GENERAL, $variant);
    }

    public function show(Request $request, MessageChannel $channel, string $template, ?MessageVariant $variant = null): View|RedirectResponse
    {
        return $template === Catalog::GENERAL && $channel === MessageChannel::Mail
            ? redirect()->route('templates.general', $variant)
            : $this->page($request, $channel, $template, $variant);
    }

    /** البريد نفسه من صنفه الفعلي ببيانات مخترعة، داخل إطار الصفحة. ترويساته في SecurityHeaders. */
    public function preview(Request $request, MessageChannel $channel, string $template, MessageVariant $variant): Response
    {
        $ref = $this->text($channel, $template, $variant);
        abort_unless($channel === MessageChannel::Mail, 404);
        // ليست صفحة يُعاد إليها بعد الحفظ، كالتنزيل في DownloadIsNotAPage.
        $request->headers->set('Purpose', 'prefetch');

        return response(Preview::mail($request->user(), $ref)['html']);
    }

    /** الحفظ التلقائي أثناء الكتابة، وزر الحفظ لمن لا يعمل عنده السكربت، واستعادة حقل، ونسخ التعديل إلى الصيغة الأخرى. */
    public function draft(Request $request, MessageChannel $channel, string $template, MessageVariant $variant): JsonResponse|RedirectResponse
    {
        $ref = $this->text($channel, $template, $variant);
        $user = $request->user();
        EditorInput::save($user, $ref, $request->only(['fields', 'options', 'seen', 'reset']));

        if ($request->expectsJson()) {
            return response()->json(['html' => view('admin.templates.show._parts', EditorPage::of($user, $ref))->render()]);
        }

        if ($request->boolean('copy')) {
            Drafts::copy($user, $ref);
            $ref = $ref->with($variant->other());

            return $this->open($ref)->with('notice', __('template_editor.copied', ['variant' => __('message_templates.variants.'.$ref->variant->value)]));
        }

        return $this->open($ref)->with('notice', __('template_editor.saved'));
    }

    /** إلى بريد مدير النظام نفسه وحده. */
    public function test(Request $request, MessageChannel $channel, string $template, MessageVariant $variant): RedirectResponse
    {
        $ref = $this->text($channel, $template, $variant);
        abort_unless($channel === MessageChannel::Mail, 404);
        EditorInput::save($request->user(), $ref, $request->only(['fields', 'options', 'seen']));
        $sent = TestMail::send($request->user(), $ref);

        return $this->open($ref)->with($sent ? 'notice' : 'error', __('template_editor.test.'.($sent ? 'sent' : 'failed')));
    }

    /** مسودات قالب، أو مسودات القناة كلها من القائمة. */
    public function publish(Request $request, MessageChannel $channel, ?string $template = null): RedirectResponse
    {
        $this->known($channel, $template);

        try {
            $count = Publisher::publish($request->user(), $channel, $template);
        } catch (PublishRefused $refused) {
            // إلى أول رسالة منعت النشر، ففيها خطؤها أو ما نشره غيره.
            $first = $refused->problems[0]['ref'] ?? null;

            return ($first === null ? $this->back($channel, $template) : redirect()->to(EditorPage::url($first)))->with('error', $refused->getMessage());
        }

        return $this->back($channel, $template)->with('notice', trans_choice('template_editor.published', $count));
    }

    public function discard(Request $request, MessageChannel $channel, ?string $template = null): RedirectResponse
    {
        $this->known($channel, $template);
        $count = Drafts::discard($request->user(), $channel, $template);

        return $this->back($channel, $template)->with('notice', trans_choice('template_editor.discarded', $count));
    }

    public function restore(Request $request, MessageChannel $channel, ?string $template = null): RedirectResponse
    {
        $this->known($channel, $template);
        Publisher::restore($request->user(), $channel, $template);

        return $this->back($channel, $template)->with('notice', __('template_editor.restored.'.($template === null ? 'all' : 'one')));
    }

    public function history(Request $request, MessageChannel $channel): View
    {
        $template = $request->query('template');
        $template = is_string($template) && Catalog::has($channel, $template) ? $template : null;
        $people = History::people($channel);
        $by = $request->integer('by');
        $by = isset($people[$by]) ? $by : null;
        $names = [...($channel === MessageChannel::Mail ? [Catalog::GENERAL] : []), ...Catalog::keys($channel)];

        return view('admin.templates.show.history', [
            'user' => $request->user(), 'channel' => $channel, 'template' => $template, 'by' => $by, 'people' => $people,
            'names' => array_combine($names, array_map(fn (string $name): string => Catalog::about($name)['name'], $names)), 'changes' => History::page($channel, $template, $by),
        ]);
    }

    /** النص الذي كان قبل هذا التعديل يعود منشورًا فورًا. */
    public function revert(Request $request, MessageChange $change): RedirectResponse
    {
        $back = redirect()->route('templates.history', array_filter([$change->channel, 'template' => $request->boolean('only') ? $change->template : null]));

        try {
            $done = Publisher::revert($request->user(), $change);
        } catch (PublishRefused $refused) {
            return $back->with('error', $refused->getMessage());
        }

        return $back->with('notice', __('template_editor.history.'.($done ? 'reverted' : 'same')));
    }

    private function page(Request $request, MessageChannel $channel, string $template, ?MessageVariant $variant): View
    {
        $this->known($channel, $template);
        $ref = $variant === null ? EditorPage::first($request->user(), $channel, $template) : $this->text($channel, $template, $variant);

        return view('admin.templates.show', EditorPage::of($request->user(), $ref));
    }

    /** نسخة من النسخ الأربع. ما لا يختلف بينها يُعدَّل معها لا وحده. */
    private function text(MessageChannel $channel, string $template, MessageVariant $variant): MessageRef
    {
        $ref = new MessageRef($channel, $template, $variant);
        abort_unless($variant !== MessageVariant::All && Catalog::knows($ref), 404);

        return $ref;
    }

    private function known(MessageChannel $channel, ?string $template): void
    {
        abort_unless($template === null || Catalog::has($channel, $template), 404);
    }

    private function open(MessageRef $ref): RedirectResponse
    {
        return redirect()->to(EditorPage::url($ref));
    }

    /** إلى النسخة أو القائمة التي طُلب منها الأمر. */
    private function back(MessageChannel $channel, ?string $template): RedirectResponse
    {
        $home = $template === null ? route('templates.index', $channel) : EditorPage::url(new MessageRef($channel, $template));
        $previous = url()->previous($home);
        $path = strtok($previous, '?#');

        return redirect()->to($path === $home || ($template !== null && str_starts_with($path, $home.'/')) ? $previous : $home);
    }
}
