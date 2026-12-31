<?php

namespace App\Support\Contracts;

use App\Models\Contract;
use App\Models\ContractSignature;
use App\Models\ContractVersion;
use App\Support\Pdf\ContractPdf;
use App\Support\Pdf\UnsupportedText;
use App\Support\Verification\Mark;
use Illuminate\Support\Facades\Log;

/** ملفات PDF للعقد: مسودة بعلامة مائية، ونسخة موقّعة برقمها وتوقيعيها. */
class ContractFiles
{
    public function draft(ContractVersion $version): string
    {
        $document = Blanks::shown($version->document);

        return $this->render($document, [
            'watermark' => __('contracts.server.text.draft', [], $document['locale']),
            'mark' => Mark::of($version->contract, $document['locale']),
            'signatures' => ['client' => self::client($version)],
        ]);
    }

    /**
     * @param  array<string, mixed>  $document
     */
    public function signed(Contract $contract, array $document): string
    {
        $signatures = $contract->signatures()->get()->mapWithKeys(fn (ContractSignature $signature): array => [
            $signature->party => [
                'entity' => $signature->entity, 'name' => $signature->name, 'title' => $signature->title,
                'date' => Values::date($signature->signed_at, $document['locale']), 'strokes' => $signature->strokes,
            ],
        ])->all();
        $seal = config('contracts.seal');
        $sealed = is_string($seal) && is_file($seal);
        $sealed || Log::warning('Contract seal is missing', ['contract' => $contract->id]);

        return $this->render($document, [
            'number' => $document['number'], 'date' => $document['date'], 'signatures' => $signatures,
            'mark' => Mark::of($contract, $document['locale'], $document['number']),
            'seal' => $sealed ? $seal : null, 'client_seal' => ClientSeal::file($contract),
        ]);
    }

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, mixed>  $options
     */
    protected function render(array $document, array $options): string
    {
        try {
            return ContractPdf::make($document, $options);
        } catch (UnsupportedText $error) {
            throw new ContractRefused('characters', ['characters' => implode(' ', array_slice($error->characters, 0, 10))]);
        }
    }

    /**
     * الموقّع عن العميل كما كُتب في هذه النسخة.
     *
     * @return array{name: string, title: string, entity: string}
     */
    public static function client(ContractVersion $version): array
    {
        return array_map(
            fn (string $key): string => (string) ($version->values[$key]['value'] ?? ''),
            ['name' => 'csign', 'title' => 'ctitle', 'entity' => 'client'],
        );
    }

    public static function draftName(ContractVersion $version): string
    {
        return __('contracts.server.text.draft_file', ['number' => $version->sharedNumber() ?: $version->number], $version->document['locale']);
    }

    public static function signedName(Contract $contract): string
    {
        return __('contracts.server.text.signed_file', ['number' => $contract->number], $contract->locale);
    }
}
