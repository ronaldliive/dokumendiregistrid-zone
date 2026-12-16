<?php

namespace App\Console\Commands;

use App\Lib\Import\ImportHealth as Health;
use App\Mail\RecheckHealthMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class ImportHealth extends Command
{
    protected $signature = 'app:import-health';
    protected $description = 'Check registry access and report stalled imports';

    public function handle(Health $health): int
    {
        $problems = $health->scan();
        $messages = [];
        foreach ($problems as $url => $reasons) {
            $messages[] = $url . ': ' . implode('; ', $reasons);
            $this->warn(end($messages));
        }
        $key = 'import-health:last-alert';
        $previous = Cache::get($key);
        $current = hash('sha256', json_encode($problems));
        if ($to = config('mail.admin.address')) {
            if (($problems && $previous !== $current) || (!$problems && $previous !== null)) {
                Mail::to($to)->send(new RecheckHealthMail($messages, recovered: !$problems, area: 'Registrite import'));
                $problems ? Cache::forever($key, $current) : Cache::forget($key);
            }
        }
        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
