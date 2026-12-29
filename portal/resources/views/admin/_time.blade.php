<time datetime="{{ $date->toIso8601String() }}">{{ $date->locale(app()->getLocale())->isoFormat(app()->getLocale() === 'ar' ? 'D MMMM YYYY، h:mm a' : 'D MMMM YYYY, h:mm A') }}</time>
