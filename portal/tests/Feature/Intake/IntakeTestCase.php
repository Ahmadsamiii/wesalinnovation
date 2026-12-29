<?php

namespace Tests\Feature\Intake;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** قالب عرض وهمي واعتماد موقّع. لا بيانات عميل حقيقي في الاختبارات. */
abstract class IntakeTestCase extends TestCase
{
    use RefreshDatabase;

    protected const SECRET = 'test-secret-not-used-anywhere';

    protected User $manager;

    private string $offers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->offers = sys_get_temp_dir().'/offers-'.bin2hex(random_bytes(6));
        File::makeDirectory($this->offers);
        config(['intake.secret' => self::SECRET, 'intake.offers_path' => $this->offers]);
        $this->manager = User::factory()->create(['email' => 'manager@wesalinnovation.sa', 'personal_email' => 'manager.inbox@example.com']);
        $this->offer();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->offers);
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    protected function offer(array $changes = [], string $code = 'TESTOFFR'): void
    {
        $task = fn (string $code, int $amount): array => [
            'code' => $code, 'name' => 'مهمة '.$code, 'name_en' => 'Task '.$code,
            'description' => 'وصف', 'description_en' => 'About', 'amount_sar' => $amount,
        ];
        $phase = fn (int $n, array $tasks): array => [
            'name' => 'مرحلة', 'name_en' => 'Phase '.$n, 'schedule' => 'الأيام', 'schedule_en' => 'Days',
            'amount_sar' => array_sum(array_column($tasks, 'amount_sar')), 'tasks' => $tasks,
            'deliverables' => [['name' => 'مخرج', 'name_en' => 'Deliverable '.$n]],
        ];

        File::put($this->offers.'/'.$code.'.json', json_encode(array_replace([
            'client' => ['name' => 'جهة تجريبية', 'name_en' => 'Sample organisation'],
            'project' => ['name' => 'منصة تجريبية', 'name_en' => 'Sample platform'],
            'manager' => ['email' => 'manager@wesalinnovation.sa', 'name' => 'مدير تجريبي', 'name_en' => 'Sample Manager', 'phone' => '0500000000'],
            'total_sar' => 300, 'duration_days' => 10,
            'phases' => [$phase(1, [$task('T01', 100), $task('T02', 50)]), $phase(2, [$task('T03', 150)])],
            'gates' => [['code' => 'G1', 'name' => 'الانطلاق', 'name_en' => 'Kickoff', 'day' => 1, 'phase' => null, 'criteria' => 'النطاق', 'criteria_en' => 'Scope']],
            'payments' => [['amount_sar' => 300, 'condition' => 'بعد التسليم', 'condition_en' => 'After delivery', 'gate' => 'G1']],
            'needs' => [['name' => 'ممثل', 'name_en' => 'A representative']],
        ], $changes), JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected function payload(array $changes = []): array
    {
        return ['event' => 'offer.approved', 'version' => 1, 'approval' => array_replace_recursive([
            'ref' => 'AP-TEST0001', 'offer' => 'TESTOFFR', 'client' => 'جهة تجريبية', 'project' => 'منصة تجريبية',
            'total_sar' => 300, 'approved_at' => '2026-12-29T11:30:41+03:00',
            'approver' => ['name' => 'سلمى التجريبية', 'phone' => '0511111111', 'email' => 'owner@example.org'],
            'accepted' => ['scope', 'timeline', 'total', 'payment', 'terms'],
            'documents' => ['technical_sha256' => 'a', 'financial_sha256' => 'b'],
        ], $changes)];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function deliver(array $payload, ?int $time = null, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $time ??= now()->getTimestamp();
        $signature ??= 'sha256='.hash_hmac('sha256', $time.'.'.$body, self::SECRET);

        return $this->call('POST', '/api/intake/offer-approved', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_IDEMPOTENCY_KEY' => $payload['approval']['ref'],
            'HTTP_X_WESAL_TIMESTAMP' => (string) $time,
            'HTTP_X_WESAL_SIGNATURE' => $signature,
        ], $body);
    }
}
