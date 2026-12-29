<?php

namespace App\Http\Controllers\Intake;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\OfferApproval;
use App\Support\Audit;
use App\Support\Intake\ApprovalData;
use App\Support\Intake\ApprovalIntake;
use App\Support\Intake\ApprovalNotices;
use App\Support\Intake\IntakeRefused;
use App\Support\Intake\Signature;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/** يستقبل اعتماد العرض من صفحة العرض: ‎201 أُنشئ، و‎200 مستلم من قبل، و‎401 و‎422 مرفوض، و‎500 تعذّر. */
class OfferApprovalController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        if (strlen($request->getContent()) > config('intake.max_body_bytes')) {
            return $this->refuse('body');
        }

        if (! Signature::valid($request)) {
            Audit::record(AuditAction::IntakeRejected, meta: ['reason' => 'signature']);

            return response()->json(['ok' => false], 401);
        }

        try {
            [$approval, $created] = ApprovalIntake::handle(ApprovalData::read($request->getContent()));
        } catch (IntakeRefused $refused) {
            Audit::record(AuditAction::IntakeRejected, meta: ['reason' => $refused->getMessage()]);

            return $this->refuse($refused->getMessage());
        } catch (Throwable $error) {
            // رسالة خطأ قاعدة البيانات تحمل اسم المعتمِد وبريده، فيُكتب نوعه ومكانه وحدهما.
            Log::error('Intake failed', ['error' => $error::class, 'at' => basename($error->getFile()).':'.$error->getLine()]);

            return response()->json(['ok' => false], 500);
        }

        if ($approval->wasRecentlyCreated) {
            Audit::record(AuditAction::IntakeAccepted, meta: ['ref' => $approval->ref, 'created' => $created]);
            // البريد بعد الرد: مهلة الصفحة 15 ثانية.
            defer(fn () => ApprovalNotices::send($approval));
        }

        return $this->accepted($approval, $created);
    }

    private function accepted(OfferApproval $approval, bool $created): JsonResponse
    {
        return response()->json(
            ['ok' => true, 'project_id' => (string) $approval->project_id, 'portal_url' => route('home')],
            $created ? 201 : 200,
        );
    }

    private function refuse(string $reason): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => $reason], 422);
    }
}
