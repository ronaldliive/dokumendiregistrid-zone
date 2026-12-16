<x-mail::message>
@if($recovered)
@if($area ?? null)
# {{ $area }}: korras

Varasemad hoiatused on lahenenud.
@else
# Dokumendikontroll töötab jälle

Daemon annab taas elumärke ja ühtegi hosti ei ole pikalt peatatud.
@endif
@else
# {{ $area ?? "Dokumendikontroll" }} vajab tähelepanu

@foreach($problems as $problem)
- {{ $problem }}
@endforeach
@endif

<x-mail::button :url="$url">
Vaata kontrolli seisu
</x-mail::button>
</x-mail::message>
