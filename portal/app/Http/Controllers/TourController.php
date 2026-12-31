<?php

namespace App\Http\Controllers;

use App\Support\Tour;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** يحفظ أن الجولة ظهرت لهذا الحساب، فلا تظهر وحدها مرة ثانية. */
class TourController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(Tour::offered($request->user()), 404);
        $name = $request->validate(['name' => ['required', 'string', Rule::in(Tour::NAMES)]])['name'];
        Tour::finish($request->user(), $name);

        return response()->noContent();
    }
}
