<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MessageChannel;
use App\Enums\MessageVariant;
use App\Http\Controllers\Controller;
use App\Support\Templates\Catalog;
use App\Support\Templates\PublishRefused;
use App\Support\Templates\Switches;
use App\Support\Templates\TemplateFilter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** إيقاف الإرسال وتشغيله، للقناة كلها أو لرسالة واحدة. */
class TemplateSwitchController extends Controller
{
    public function channel(Request $request, MessageChannel $channel): RedirectResponse
    {
        $on = $this->wanted($request, $channel);
        Switches::set($request->user(), $channel, null, $on);

        return redirect()->route('templates.index', ['channel' => $channel] + TemplateFilter::of($request)->query())
            ->with('notice', __('templates.master.'.$channel->value.($on ? '.started' : '.stopped')));
    }

    public function template(Request $request, MessageChannel $channel, string $template): RedirectResponse
    {
        $on = $this->wanted($request, $channel);
        abort_unless($template !== Catalog::GENERAL && Catalog::has($channel, $template), 404);
        $back = $this->page($request, $channel, $template);

        try {
            Switches::set($request->user(), $channel, $template, $on);
        } catch (PublishRefused $refused) {
            return $back->with('error', $refused->getMessage());
        }

        return $back;
    }

    /** ما لا مزود له لا يرسل، فلا مفتاح له. */
    private function wanted(Request $request, MessageChannel $channel): bool
    {
        abort_unless($channel->isConnected(), 404);
        $request->validate(['on' => ['required', 'boolean']]);

        return $request->boolean('on');
    }

    /** من صفحة الرسالة يعود إلى نسختها، ومن القائمة إلى الرسالة نفسها فيها. */
    private function page(Request $request, MessageChannel $channel, string $template): RedirectResponse
    {
        $variant = $request->enum('variant', MessageVariant::class);

        return $variant === null
            ? redirect()->route('templates.index', ['channel' => $channel] + TemplateFilter::of($request)->query())->withFragment('m-'.strtr($template, '._', '--'))
            : redirect()->route('templates.show', [$channel, $template, $variant]);
    }
}
