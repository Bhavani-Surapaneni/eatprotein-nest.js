<?php

namespace App\Commands;

use App\Libraries\Subscriptions\Scheduler;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Runs the subscription scheduler: rolls the delivery window forward and turns
 * deliveries past their cutoff into normal orders. Safe to run often and
 * twice at once. Cron, every 15 minutes:
 *
 *   *\/15 * * * * cd /path/to/api && php spark subscriptions:schedule
 */
class SubscriptionsSchedule extends BaseCommand
{
    protected $group = 'Subscriptions';
    protected $name = 'subscriptions:schedule';
    protected $description = 'Generates upcoming subscription deliveries and creates orders for those past the cutoff.';
    protected $usage = 'subscriptions:schedule';

    public function run(array $params)
    {
        $r = Scheduler::run();
        if (!$r['ran']) {
            CLI::write($r['message']);
            return;
        }
        CLI::write(sprintf(
            'today=%s synced=%d pausesEnded=%d generated=%d ordersCreated=%d failed=%d cancelled=%d completed=%d',
            $r['today'], $r['statusesSynced'], $r['pausesEnded'], $r['deliveriesGenerated'],
            $r['ordersCreated'], $r['deliveriesFailed'], $r['deliveriesCancelled'], $r['subscriptionsCompleted']
        ));
        foreach ($r['failures'] as $f) CLI::write("  failed delivery {$f['deliveryId']}: {$f['reasonCode']}");
    }
}
