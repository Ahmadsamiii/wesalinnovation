<?php

namespace App\Http\Controllers\Projects;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\ProjectAccess;
use Illuminate\Http\Request;

abstract class ProjectBaseController extends Controller
{
    /**
     * دور المستخدم في المشروع. من لا يصل إليه يُجاب 404 فلا يعرف بوجوده،
     * ومن يصل وليس له هذا الفعل يُجاب 403.
     */
    protected function role(Request $request, Project $project, string ...$allowed): string
    {
        $role = ProjectAccess::role($request->user(), $project);
        abort_if($role === null, 404);
        abort_if($allowed !== [] && ! in_array($role, $allowed, true), 403);

        return $role;
    }
}
