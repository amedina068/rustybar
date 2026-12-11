{{-- AlertMail escapes the markdown characters of the event text. --}}
<x-mail::message>
# {{ $headline }}

{{ $summary }}

@if ($facts !== [])
<x-mail::table>
| | |
|:--|:--|
@foreach ($facts as $label => $value)
| {{ $label }} | {{ $value }} |
@endforeach
</x-mail::table>
@endif

@if ($url)
<x-mail::button :url="$url">
Open the issue
</x-mail::button>
@endif

You get this email because a rustybar alert rule sends to this address.
</x-mail::message>
