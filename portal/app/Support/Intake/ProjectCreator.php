<?php

namespace App\Support\Intake;

use App\Models\Client;
use App\Models\Contract;
use App\Models\Project;
use App\Models\ProjectPhase;
use App\Models\User;
use App\Support\Roles\ProjectHandover;

/** ينشئ المشروع بخطته من قالب العرض. يُستدعى داخل معاملة واحدة. */
class ProjectCreator
{
    /**
     * @param  array<string, mixed>  $template
     */
    public static function create(string $offer, array $template): Project
    {
        $manager = User::where('email', mb_strtolower($template['manager']['email']))->first();

        if ($manager === null || $manager->isClient()) {
            throw new IntakeRefused('manager_account_missing');
        }

        $lead = ProjectHandover::assignee($manager);
        $client = Client::firstOrCreate(['name' => $template['client']['name']], ['name_en' => $template['client']['name_en'] ?? null]);
        $project = Project::create([
            'client_id' => $client->id,
            'manager_id' => $lead->id,
            'offer_code' => $offer,
            'name' => $template['project']['name'],
            'name_en' => $template['project']['name_en'] ?? null,
            ...($lead->is($manager) ? self::named($template['manager']) : ProjectHandover::card($lead)),
            'total_halalas' => OfferTemplate::halalas($template['total_sar']),
            'duration_days' => $template['duration_days'],
        ]);
        self::plan($project, $template);
        Contract::of($project);

        return $project;
    }

    /**
     * @param  array<string, mixed>  $manager
     * @return array<string, ?string>
     */
    private static function named(array $manager): array
    {
        return ['manager_name' => $manager['name'], 'manager_name_en' => $manager['name_en'] ?? null, 'manager_phone' => $manager['phone']];
    }

    /**
     * @param  array<string, mixed>  $template
     */
    private static function plan(Project $project, array $template): void
    {
        foreach ($template['phases'] as $index => $data) {
            self::phase($project, $index + 1, $data);
        }

        foreach ($template['gates'] as $gate) {
            $project->gates()->create([
                'code' => $gate['code'], 'name' => $gate['name'], 'name_en' => $gate['name_en'] ?? null,
                'phase_position' => $gate['phase'] ?? null,
                'working_day' => $gate['day'], 'criteria' => $gate['criteria'], 'criteria_en' => $gate['criteria_en'] ?? null,
            ]);
        }

        foreach ($template['payments'] as $payment) {
            $project->payments()->create([
                'amount_halalas' => OfferTemplate::halalas($payment['amount_sar']),
                'gate_code' => $payment['gate'] ?? null,
                'condition' => $payment['condition'], 'condition_en' => $payment['condition_en'] ?? null,
            ]);
        }

        foreach ($template['needs'] as $index => $need) {
            $project->needs()->create(['position' => $index + 1, 'name' => $need['name'], 'name_en' => $need['name_en'] ?? null]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function phase(Project $project, int $position, array $data): void
    {
        /** @var ProjectPhase $phase */
        $phase = $project->phases()->create([
            'position' => $position, 'name' => $data['name'], 'name_en' => $data['name_en'] ?? null,
            'schedule' => $data['schedule'], 'schedule_en' => $data['schedule_en'] ?? null,
            'amount_halalas' => OfferTemplate::halalas($data['amount_sar']),
        ]);

        foreach ($data['tasks'] as $task) {
            $project->tasks()->create([
                'project_phase_id' => $phase->id, 'code' => $task['code'], 'name' => $task['name'],
                'name_en' => $task['name_en'] ?? null, 'description' => $task['description'],
                'description_en' => $task['description_en'] ?? null, 'amount_halalas' => OfferTemplate::halalas($task['amount_sar']),
            ]);
        }

        foreach ($data['deliverables'] as $item) {
            $project->deliverables()->create([
                'project_phase_id' => $phase->id, 'name' => $item['name'], 'name_en' => $item['name_en'] ?? null,
            ]);
        }
    }
}
