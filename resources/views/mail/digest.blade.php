<x-mail::message>
# {{ __('Good morning, :name', ['name' => $name]) }}

@foreach ($sections as $section)
## {{ $section['title'] }}

@foreach ($section['lines'] as $line)
- [{{ $line['title'] }}]({{ $line['url'] }}){{ $line['body'] !== null && $line['body'] !== '' ? ' — '.$line['body'] : '' }}
@endforeach

@endforeach
<x-mail::button :url="url('/')">
{{ __('Open Khazna') }}
</x-mail::button>

<small>{{ __('You get this email because the daily digest is on in your notification preferences.') }}</small>
</x-mail::message>
