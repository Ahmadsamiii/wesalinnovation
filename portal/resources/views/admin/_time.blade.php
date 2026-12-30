<time datetime="{{ $date->toIso8601String() }}">{{ $date->locale(app()->getLocale())->isoFormat(\App\Support\DayFormat::moment()) }}</time>
