<?php

namespace App\Http\Controllers\Contracts;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Contracts\ContractAccess;
use App\Support\Contracts\ContractRefused;
use App\Support\Contracts\Document;
use App\Support\Contracts\Templates;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** صيغ العقود. تعديلها يسري على العقود الجديدة فقط. */
class TemplateController extends Controller
{
    public function index(Request $request): View
    {
        return view('contracts.templates', ['user' => $this->staff($request), 'templates' => [...Templates::all('ar'), ...Templates::all('en')]]);
    }

    public function edit(Request $request, string $template): View
    {
        $user = $this->staff($request);
        $found = Templates::find($template) ?? abort(404);
        $key = $request->query('part');
        $part = is_string($key) ? Document::part($found['document'], $key) : $found['document']['parts'][0];
        abort_if($part === null, 404);

        return view('contracts.template-edit', ['user' => $user, 'part' => $part, 'loaded' => Document::fingerprint($part), 'template' => $found + ['parts' => $found['document']['parts']]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->staff($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'kind' => ['required', Rule::in(Templates::KINDS)], 'locale' => ['required', Rule::in(Templates::LOCALES)],
        ]);
        $this->mustBeLatin($data['locale'], $data['name']);

        return redirect()->route('contracts.templates.edit', Templates::add($data['kind'], $data['locale'], $data['name'], $user))
            ->with('notice', __('contracts.server.notice.template_added'));
    }

    public function update(Request $request, string $template): RedirectResponse
    {
        $user = $this->staff($request);
        $found = Templates::find($template) ?? abort(404);
        $data = $request->validate([
            'part' => ['required', 'string', 'max:12'], 'loaded' => ['required', 'string', 'max:64'], 'title' => ['nullable', 'string', 'max:200'], 'name' => ['required', 'string', 'max:120'],
            'blocks' => ['nullable', 'array', 'max:400'], 'blocks.*' => ['nullable', 'string'],
            'cells' => ['nullable', 'array', 'max:20'], 'cells.*' => ['array', 'max:400'], 'cells.*.*' => ['array', 'max:20'], 'cells.*.*.*' => ['nullable', 'string'],
        ]);
        $this->mustBeLatin($found['locale'], json_encode($data, JSON_UNESCAPED_UNICODE));
        Templates::change($template, $data, $user);

        return redirect()->route('contracts.templates.edit', [$template, 'part' => $data['part']])->with('notice', __('contracts.server.notice.template'));
    }

    private function staff(Request $request): User
    {
        abort_unless(ContractAccess::staff($request->user()), 404);

        return $request->user();
    }

    private function mustBeLatin(string $locale, string $text): void
    {
        if ($locale === 'en' && preg_match('/\p{Arabic}/u', $text) === 1) {
            throw new ContractRefused('foreign_template');
        }
    }
}
