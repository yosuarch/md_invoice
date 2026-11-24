<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\ContractService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * Scheduled job (database.md §8c): contracts past their end date → EXPIRED, customer contracts fully invoiced and
 * paid → COMPLETED, reminder tasks + notifications (30 days before the end, 80 % / 100 % of the value; once each).
 * Run once a day after invoices:mark-overdue. Idempotent. This is a permanent command.
 */
class CheckContracts extends BaseCommand
{
    protected $group       = 'Invoicing';
    protected $name        = 'contracts:check';
    protected $description = 'Expire / complete contracts and create contract reminders (run daily).';
    protected $usage       = 'contracts:check';

    /**
     * @param array<int|string, string|null> $params Unused.
     *
     * @return int Exit code (0 = success).
     */
    public function run(array $params): int
    {
        try {
            $result = (new ContractService())->check();
        } catch (Throwable $e) {
            log_message('error', 'contracts:check failed: {message}', ['message' => $e->getMessage()]);
            CLI::error('Failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write(sprintf('Contracts expired: %d, completed: %d, reminders: %d.', $result['expired'], $result['completed'], $result['reminders']));

        return EXIT_SUCCESS;
    }
}
