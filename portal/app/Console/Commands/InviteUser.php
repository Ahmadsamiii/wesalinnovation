<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Support\Staff\Invitations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('portal:invite {email : بريد الشركة} {--personal= : البريد الشخصي} {--name=} {--name-en=} {--gender= : male أو female} {--honorific= : hrh أو hh أو mali أو fadl أو sheikh أو prof أو dr أو eng أو ust، ويغيّره المدعو عند التفعيل} {--title=} {--title-en=} {--department= : رمز القسم}')]
#[Description('ينشئ حسابًا في البوابة ويرسل دعوة التفعيل إلى البريد الشخصي')]
class InviteUser extends Command
{
    public function handle(): int
    {
        $data = $this->formData();
        $validator = Validator::make($data, Invitations::rules($this->option('gender')));

        if ($validator->fails()) {
            return $this->refuse(...$validator->errors()->all());
        }

        if (($code = $this->option('department')) !== null) {
            $data['department_id'] = Department::where('code', $code)->value('id');

            if ($data['department_id'] === null) {
                return $this->refuse('No department with code '.$code);
            }
        }

        $user = Invitations::save($data, null);

        if ($user === null) {
            return $this->refuse('This account cannot be invited: it is already active, or it belongs to a client.');
        }

        if (! Invitations::send($user, null)) {
            return $this->refuse('The account is saved, but the mail server refused the invitation. Run the command again.');
        }

        $this->info('Invitation sent to the personal email of '.$user->email);

        return self::SUCCESS;
    }

    private function refuse(string ...$messages): int
    {
        foreach ($messages as $message) {
            $this->error($message);
        }

        return self::FAILURE;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(): array
    {
        return [
            'email' => Str::lower((string) $this->argument('email')),
            'personal_email' => $this->option('personal'),
            'name' => $this->option('name'),
            'name_en' => $this->option('name-en'),
            'gender' => $this->option('gender'),
            'honorific' => $this->option('honorific'),
            'job_title' => $this->option('title'),
            'job_title_en' => $this->option('title-en'),
        ];
    }
}
