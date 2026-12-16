@php($disk = \Illuminate\Support\Facades\Cache::get(\App\Console\Commands\DiskHealthCheck::SNAPSHOT))
<section class="mb-4 border rounded p-4">
    <h2 class="font-bold">Kettaruum ja andmebaas</h2>
    @if(!$disk)
        <p>Kontroll pole veel jooksnud.</p>
    @else
        <p>Kontrollitud: {{ $disk['checked_at'] }}</p>
        <ul>
        @foreach($disk['mounts'] as $label => $mount)
            <li>{{ $label }}: {{ $mount ? sprintf('%.1f%% kasutusel; %.2f GiB vaba', $mount['percent'], $mount['free'] / 1073741824) : 'näit puudub' }}</li>
        @endforeach
        </ul>
        @if($disk['database_bytes'] !== null)
            <p>PostgreSQL: {{ sprintf('%.2f GiB', $disk['database_bytes'] / 1073741824) }}.
            24 tunni muutus: {{ $disk['growth_bytes'] === null ? 'varasem mõõtmine puudub' : sprintf('%+.2f GiB', $disk['growth_bytes'] / 1073741824) }}.</p>
        @endif
        @foreach($disk['issues'] as $message)
            <p class="font-bold">{{ $message }}</p>
        @endforeach
    @endif
</section>
