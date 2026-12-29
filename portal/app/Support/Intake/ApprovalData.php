<?php

namespace App\Support\Intake;

use Closure;
use Illuminate\Support\Facades\Validator;

/** حقول طلب «offer.approved» كما في عقد الربط. */
class ApprovalData
{
    private const ACCEPTED = ['scope', 'timeline', 'total', 'payment', 'terms'];

    /**
     * @return array<string, mixed> قسم «approval» بعد التحقق.
     */
    public static function read(string $body): array
    {
        $payload = json_decode($body, true);

        if (! is_array($payload)) {
            throw new IntakeRefused('body');
        }

        $validator = Validator::make($payload, self::rules());

        if ($validator->fails()) {
            // اسم الحقل وحده، لا قيمته.
            throw new IntakeRefused($validator->errors()->keys()[0]);
        }

        $approval = $validator->validated()['approval'];

        if (array_diff(self::ACCEPTED, $approval['accepted']) !== []) {
            throw new IntakeRefused('approval.accepted');
        }

        return $approval;
    }

    /**
     * @return array<string, list<mixed>>
     */
    private static function rules(): array
    {
        return [
            'event' => ['required', 'in:offer.approved'],
            'version' => ['required', 'integer', 'in:1'],
            'approval.ref' => ['required', 'string', 'regex:/\AAP-[A-Z0-9]{4,20}\z/'],
            // يُستعمل اسمًا لملف القالب، فحروف وأرقام وحدها.
            'approval.offer' => ['required', 'string', 'regex:/\A[A-Z0-9]{4,20}\z/'],
            'approval.total_sar' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'approval.approved_at' => ['required', 'date'],
            'approval.approver.name' => ['required', 'string', 'max:100', 'not_regex:/[\x00-\x1F<>]|:\/\//'],
            'approval.approver.phone' => ['required', 'string', 'regex:/\A\+?[0-9]{9,15}\z/'],
            'approval.approver.email' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._%+\-]+@[A-Za-z0-9\-]+(\.[A-Za-z0-9\-]+)+\z/'],
            'approval.accepted' => ['required', 'array', 'max:20'],
            'approval.documents' => ['nullable', 'array', 'max:5'],
            'approval.documents.*' => ['string', 'max:128'],
            'approval.document_url' => ['nullable', 'string', 'max:500', self::ourDocument(...)],
        ];
    }

    /** رابط يظهر زرًا في بريد باسم وصال: https ومن نطاقها وحده. */
    private static function ourDocument(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = parse_url((string) $value);
        $host = strtolower($parts['host'] ?? '');
        $domain = config('intake.document_domain');
        $ours = $host === $domain || str_ends_with($host, '.'.$domain);

        if (($parts['scheme'] ?? '') !== 'https' || ! $ours || isset($parts['user'])) {
            $fail('document_url');
        }
    }
}
