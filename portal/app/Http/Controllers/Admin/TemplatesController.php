<?php

namespace App\Http\Controllers\Admin;

use App\Enums\MessageChannel;
use App\Http\Controllers\Controller;
use App\Models\MessageText;
use App\Support\Templates\Catalog;
use App\Support\Templates\Drafts;
use App\Support\Templates\EditorView;
use App\Support\Templates\Switches;
use App\Support\Templates\TemplateFilter;
use App\Support\Templates\TemplateList;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** قوالب الرسائل: الإشعارات، والبريد الإلكتروني، والرسائل النصية، وWhatsApp. */
class TemplatesController extends Controller
{
    public function index(Request $request, MessageChannel $channel = MessageChannel::Mail): View
    {
        $user = $request->user();
        $filter = TemplateFilter::of($request);

        return view('admin.templates.index', [
            'user' => $user, 'channel' => $channel, 'filter' => $filter,
            'counts' => array_combine(array_column(MessageChannel::cases(), 'value'), array_map(fn (MessageChannel $one): int => count(Catalog::keys($one)), MessageChannel::cases())),
            'isOn' => Switches::isChannelOn($channel),
            'general' => $channel === MessageChannel::Mail ? EditorView::general($user) : null,
            'pending' => Drafts::pending($user, $channel),
            'edited' => MessageText::where('channel', $channel)->whereNotNull('content')->distinct()->count('template'),
        ] + TemplateList::of($user, $channel, $filter));
    }
}
