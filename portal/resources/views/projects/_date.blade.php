<time datetime="{{ $date->toDateString() }}">{{ $date->copy()->locale(app()->getLocale())->isoFormat('D MMMM YYYY') }}</time>
