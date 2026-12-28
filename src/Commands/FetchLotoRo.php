<?php

namespace LHDev\LotoRo\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Exceptions\HttpResponseException;
use LHDev\LotoRo\Http\Controllers\LotoRo;

class FetchLotoRo extends Command
{
    protected $signature = 'lotoro:fetch
                            {--type= : The type of lottery to fetch (649, 540, or all)}
                            {--from-year= : The year to fetch data for (4 digits)}
                            {--from-month= : The month to fetch data for (without leading zeros)}
                            {--to-year= : The year to fetch data up to (4 digits).}
                            {--to-month= : The month to fetch data up to (without leading zeros)}';

    protected $description = 'Fetch the Romanian lottery results history';

    public function handle(): int
    {
        // the type of lottery to fetch is a required option
        $methods = match($this->option('type')) {
            '649' => ['fetch649'],
            '540' => ['fetch540'],
            'all' => ['fetch649', 'fetch540'],
            default => [],
        };

        if($methods === []) {
            $this->error('The --type option requires a valid type to be specified. Use 649, 540, or all. Example: --type=649');

            return self::FAILURE;
        }

        $controller = new LotoRo(
            $this->option('from-year'),
            $this->option('from-month'),
            $this->option('to-year'),
            $this->option('to-month'),
        );

        $controller->onProgress(fn(string $message, string $level) => $level === 'error' ? $this->error($message) : $this->line($message));

        $exitCode = self::SUCCESS;

        foreach($methods as $method) {
            try {
                $response = $controller->$method();
            } catch(HttpResponseException $e) {
                $response = $e->getResponse();
            }

            $message = $response->getData()->message;

            if($response->isSuccessful()) {
                $this->info($message);
            } else {
                $this->error($message);

                $exitCode = self::FAILURE;
            }
        }

        return $exitCode;
    }
}
