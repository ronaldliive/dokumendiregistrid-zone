<x-mail::message>
@if($recovered)
# Kettaruumi seis normaliseerus
@else
# Kettaruumi kontroll vajab tähelepanu

@foreach($problems as $problem)
- {{ $problem }}
@endforeach
@endif

<x-mail::button :url="$url">
Vaata kontrolli seisu
</x-mail::button>
</x-mail::message>
