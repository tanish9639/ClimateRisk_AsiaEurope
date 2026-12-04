<?php

namespace App\Console\Commands;

use App\Jobs\ProcessClimateDataset;
use App\Models\Dataset;
use Illuminate\Console\Command;

class ImportClimateObservations extends Command
{
    protected $signature = 'climate:import {path : A source-derived CSV} {--dataset= : Dataset id} {--queue : Queue the import instead of running it now}';
    protected $description = 'Validate and import source-derived regional climate observations without imputing missing values.';

    public function handle(): int
    {
        $path = realpath($this->argument('path'));
        if (! $path || ! is_readable($path)) { $this->error('The supplied CSV cannot be read.'); return self::FAILURE; }
        $dataset = Dataset::find($this->option('dataset'));
        if (! $dataset) { $this->error('Pass a registered dataset id with --dataset.'); return self::FAILURE; }
        if ($this->option('queue')) { ProcessClimateDataset::dispatch($path, $dataset->id); $this->info('Import queued.'); return self::SUCCESS; }
        $result = ProcessClimateDataset::import($path, $dataset);
        $this->info("Imported {$result['imported']} records; skipped {$result['skipped']} rows with explicit validation errors.");
        return self::SUCCESS;
    }
}
