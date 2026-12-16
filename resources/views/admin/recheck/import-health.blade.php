@php
    $importHealth = app(\App\Lib\Import\ImportHealth::class);
    $importStates = \Illuminate\Support\Facades\DB::table('registry_import_health')->get()->keyBy('registry_url');
@endphp
<details class="border rounded p-4 mb-6">
    <summary class="font-semibold">Registrite impordi tervis</summary>
    <div class="overflow-x-auto mt-3">
        <table class="w-full text-sm text-left">
            <thead><tr><th>Register</th><th>Viimane edukas import</th><th>Viimane uus dokument</th><th>Seis</th></tr></thead>
            <tbody>
            @foreach($importHealth->registries() as $registryUrl => $registry)
                @php($state = $importStates->get($registryUrl))
                @php($problems = $state ? $importHealth->problems($state) : [])
                <tr class="border-t">
                    <td>{{ $registry['name'] }}</td><td>{{ $state->last_success_at ?? '—' }}</td>
                    <td>{{ $state->last_new_document_at ?? '—' }}</td>
                    <td>{{ !$state ? 'Kontrollimata' : ($problems ? implode('; ', $problems) : 'Hoiatusi pole') }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</details>
