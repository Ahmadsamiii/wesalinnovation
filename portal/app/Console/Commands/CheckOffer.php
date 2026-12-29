<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Intake\IntakeRefused;
use App\Support\Intake\OfferTemplate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('portal:offer-check {offer : رمز العرض}')]
#[Description('يفحص ملف قالب العرض قبل أن يصل اعتماده')]
class CheckOffer extends Command
{
    public function handle(): int
    {
        try {
            $template = OfferTemplate::load($this->argument('offer'));
        } catch (IntakeRefused $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }

        $tasks = array_sum(array_map(fn (array $phase): int => count($phase['tasks']), $template['phases']));
        $this->info(sprintf('phases: %d, tasks: %d, gates: %d, payments: %d, total: %s SAR',
            count($template['phases']), $tasks, count($template['gates']), count($template['payments']), number_format($template['total_sar'])));

        if (($missing = OfferTemplate::missingEnglish($template)) > 0) {
            $this->warn($missing.' texts have no English version and will show in Arabic on English pages.');
        }

        if (! User::where('email', mb_strtolower($template['manager']['email']))->exists()) {
            $this->error('The manager has no portal account yet. Invite them before the approval arrives.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
