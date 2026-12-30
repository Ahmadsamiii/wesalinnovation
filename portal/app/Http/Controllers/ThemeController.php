<?php

namespace App\Http\Controllers;

use App\Support\Theme;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ThemeController extends Controller
{
    public function __invoke(Request $request, string $theme): Response
    {
        abort_unless(in_array($theme, Theme::THEMES, true), 404);

        Theme::remember($theme);
        $request->user()?->forceFill(['theme' => $theme])->save();

        // الصفحة تبدّل ألوانها بنفسها، فلا يضيع ما كُتب فيها. وبلا برمجة يُعاد إليها.
        return $request->ajax() ? response()->noContent() : $this->backInside($request);
    }
}
