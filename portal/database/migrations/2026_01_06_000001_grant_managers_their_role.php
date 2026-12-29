<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** من يدير مشروعًا قبل وجود شاشة الأدوار يُمنح الدور، فيظهر فيها ويمكن سحبه. */
return new class extends Migration
{
    public function up(): void
    {
        $managers = DB::table('projects')->join('users', 'users.id', '=', 'projects.manager_id')
            ->where('users.kind', 'staff')->where('users.status', '!=', 'suspended')->distinct()->pluck('users.id');

        foreach ($managers as $id) {
            DB::table('role_assignments')->insertOrIgnore([
                'user_id' => $id, 'system' => 'projects', 'role' => 'project_manager', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** لا يُسحب عند التراجع: لا يُعرف من مُنح الدور هنا ومن مُنحه بالأمر. */
    public function down(): void {}
};
