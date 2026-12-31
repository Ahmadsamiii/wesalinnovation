<?php

namespace App\Console\Commands;

use App\Enums\AuditAction;
use App\Models\Department;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('portal:department {code : رمز قصير بالإنجليزية} {--name=} {--name-en=} {--manager= : بريد الشركة لمدير القسم، وفارغًا لإعفائه}')]
#[Description('ينشئ قسمًا أو يحدّثه ويعيّن مديره أو يعفيه')]
class SaveDepartment extends Command
{
    public function handle(): int
    {
        $validator = Validator::make(
            ['code' => $this->argument('code'), 'name' => $this->option('name'), 'name_en' => $this->option('name-en')],
            [
                'code' => ['required', 'regex:/\A[a-z0-9\-]{1,40}\z/'],
                'name' => ['nullable', 'string', 'max:100'],
                'name_en' => ['nullable', 'string', 'max:100'],
            ],
        );

        if ($validator->fails()) {
            return $this->refuse($validator->errors()->first());
        }

        $department = Department::firstOrNew(['code' => $this->argument('code')]);
        $before = $department->only(['name', 'name_en', 'manager_id']);
        $department->fill(array_filter(['name' => $this->option('name'), 'name_en' => $this->option('name-en')]));

        if ($department->name === null || $department->name_en === null) {
            return $this->refuse('A new department needs --name and --name-en.');
        }

        if (($email = $this->option('manager')) !== null) {
            $manager = $email === '' ? null : User::where('email', mb_strtolower($email))->first();

            if ($email !== '' && ! $manager?->isStaff()) {
                return $this->refuse('No staff account for '.$email);
            }

            $department->manager_id = $manager?->id;
        }

        $this->save($department, $before);

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $before
     */
    private function save(Department $department, array $before): void
    {
        if ($department->exists && ! $department->isDirty()) {
            $this->info('Nothing to change.');

            return;
        }

        $department->save();
        Audit::record(AuditAction::DepartmentSaved, meta: [
            'code' => $department->code,
            'before' => $before,
            'after' => $department->only(['name', 'name_en', 'manager_id']),
            'by' => Audit::operator(),
        ]);
        $this->info('Saved department '.$department->code);
    }

    private function refuse(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }
}
