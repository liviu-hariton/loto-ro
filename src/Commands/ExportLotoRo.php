<?php

namespace LHDev\LotoRo\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use LHDev\LotoRo\Http\Controllers\LotoRo;
use Symfony\Component\Console\Output\OutputInterface;

class ExportLotoRo extends Command
{
    protected $signature = 'lotoro:export
                            {--type= : The type of lottery to export (649 or 540) - default is both}
                            {--from-year= : The starting year for the data export (4 digits)}
                            {--from-month= : The starting month for the data export (without leading zeros)}
                            {--to-year= : The ending year for the data export (4 digits)}
                            {--to-month= : The ending month for the data export (without leading zeros)}
                            {--format= : The format of the export (JSON or CSV) - default is <info>JSON</info>}
                            {--mode= : The mode of the export (view, save) - default is <info>save</info>}';

    protected $description = 'Export the locally saved Romanian lottery results data';

    public function handle(): int
    {
        $mode = strtolower($this->option('mode') ?? 'save');

        // there is no browser to download the file, so it is saved instead
        if($mode === 'download') {
            $mode = 'save';
        }

        $request = new Request([
            'draw_type' => $this->option('type'),
            'from-year' => $this->option('from-year'),
            'from-month' => $this->option('from-month'),
            'to-year' => $this->option('to-year'),
            'to-month' => $this->option('to-month'),
            'format' => $this->option('format'),
            'mode' => $mode,
        ]);

        try {
            $response = (new LotoRo())->exportData($request);
        } catch(HttpResponseException $e) {
            $this->error('Data export failed: '.$e->getResponse()->getData()->message);

            return self::FAILURE;
        }

        if($mode === 'view') {
            $this->output->write($response->getContent(), true, OutputInterface::OUTPUT_RAW);
        } else {
            $this->info('Data export completed successfully: '.$response->getData()->path);
        }

        return self::SUCCESS;
    }
}
