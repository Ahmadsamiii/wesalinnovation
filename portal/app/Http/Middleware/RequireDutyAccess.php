<?php

namespace App\Http\Middleware;

use App\Support\Duties\DutyAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** شاشات الالتزامات النظامية لمن له فيها دور. غيره يُجاب 404 فلا يعرف بوجودها. */
class RequireDutyAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(DutyAccess::allows($request->user()), 404);

        return $next($request);
    }
}
