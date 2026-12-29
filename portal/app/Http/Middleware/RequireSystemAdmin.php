<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** شاشات إدارة النظام لمدير النظام وحده. غيره يُجاب 404 فلا يعرف بوجودها. */
class RequireSystemAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(Access::isAdmin($request->user()), 404);

        return $next($request);
    }
}
