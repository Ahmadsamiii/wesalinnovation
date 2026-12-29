<?php

namespace App\Console\Commands;

use App\Models\Holiday;
use App\Support\Projects\Gates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('portal:holiday {date? : مثل 2027-02-22} {name? : اسم الإجازة} {--remove}')]
#[Description('الإجازات الرسمية التي لا تُحسب من أيام العمل')]
class ManageHoliday extends Command
{
    public function handle(): int
    {
        $date = $this->argument('date');

        if ($date === null) {
            $this->table(['date', 'name'], Holiday::orderBy('date')->get(['date', 'name'])->toArray());

            return self::SUCCESS;
        }

        if (Validator::make(['date' => $date], ['date' => 'date_format:Y-m-d'])->fails()) {
            $this->error('Write the date as YYYY-MM-DD.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            Holiday::whereDate('date', $date)->delete();
        } else {
            Holiday::updateOrCreate(['date' => $date], ['name' => $this->argument('name') ?? $date]);
        }

        Gates::reschedule();
        $this->info('Done.');

        return self::SUCCESS;
    }
}
