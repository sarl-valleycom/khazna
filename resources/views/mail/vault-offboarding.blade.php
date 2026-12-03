<x-mail::message>
# {{ __('Hello :name', ['name' => $name]) }}

{{ trans_choice('{1} :person no longer has vault access. In the last 12 months they revealed this credential: change its secret, or confirm it no longer works.|[2,*] :person no longer has vault access. In the last 12 months they revealed these :count credentials: change each secret, or confirm it no longer works.', count($rows), ['person' => $person]) }}

@foreach ($rows as $row)
- **{{ $row['label'] }}** ({{ $row['kind'] }}){{ $row['client'] !== null ? ' — '.$row['client'] : '' }}{{ $row['service'] !== null ? ', '.$row['service'] : '' }}: {{ trans_choice('{1} revealed once|[2,*] revealed :count times', $row['reveals']) }}{{ $row['done'] ? ' · '.__('already changed') : '' }}
@endforeach

<x-mail::button :url="$url">
{{ __('Open the checklist') }}
</x-mail::button>
</x-mail::message>
