<?php

namespace Tests\Feature\Engagements;

use App\Enums\MemberRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** الرجوع إلى إصدار لا يعرف مقدم الخدمة: لا يبقى في القاعدة دور ولا نوع حساب لا يعرفهما. */
class EngagementRollbackTest extends EngagementTestCase
{
    public function test_going_back_leaves_no_role_or_account_the_older_release_cannot_read(): void
    {
        $provider = User::factory()->create(['kind' => 'provider', 'email' => self::PERSON]);
        $this->project->members()->create(['user_id' => $provider->id, 'role' => MemberRole::Team, 'starts_on' => '2027-01-03', 'ends_on' => '2027-02-03']);

        foreach (['2026_01_16_000001_add_dates_to_project_members', '2026_01_16_000000_create_engagements'] as $name) {
            $this->migration($name)->down();
        }

        $this->assertSame(['owner'], DB::table('project_members')->distinct()->pluck('role')->all());
        $this->assertFalse(Schema::hasTable('engagements'));
        $this->assertFalse(Schema::hasColumn('project_members', 'ends_on'));
        $row = DB::table('users')->find($provider->id);
        $this->assertSame(['client', UserStatus::Suspended->value], [$row->kind, $row->status]);
        $this->assertSame(0, DB::table('users')->where('kind', 'provider')->count());
    }

    /** السكربت يغلق البوابة لكل ترحيل بلا هذا السطر. */
    public function test_the_deployment_does_not_close_the_portal_for_new_tables(): void
    {
        foreach (glob(database_path('migrations/2026_01_16_*.php')) as $file) {
            $this->assertMatchesRegularExpression('~^// نشر بلا إغلاق: .+$~mu', file_get_contents($file), basename($file));
        }
    }

    private function migration(string $name): Migration
    {
        return require database_path('migrations/'.$name.'.php');
    }
}
