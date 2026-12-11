<?php

namespace App\Commands;

use App\Libraries\Nutrition\Enrichment;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Advances the catalog auto-fill started from the admin panel, so it keeps
 * going without a browser polling the progress. Cron, every minute:
 *
 *   * * * * * cd /path/to/api && php spark nutrition:autofill 50
 */
class NutritionAutofill extends BaseCommand
{
    protected $group = 'Nutrition';
    protected $name = 'nutrition:autofill';
    protected $description = 'Works on the nutrition auto-fill batch for up to N seconds (default 50).';
    protected $usage = 'nutrition:autofill [seconds]';

    public function run(array $params)
    {
        $seconds = max(1, (int) ($params[0] ?? 50));
        $progress = Enrichment::batchProgress($seconds);
        CLI::write(sprintf(
            'running=%s processed=%d/%d applied=%d suggested=%d noMatch=%d errors=%d',
            $progress['running'] ? 'yes' : 'no',
            $progress['processed'],
            $progress['total'],
            $progress['applied'],
            $progress['suggested'],
            $progress['noMatch'],
            $progress['errors']
        ));
    }
}
