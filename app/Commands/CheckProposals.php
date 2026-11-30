<?php

declare(strict_types=1);

namespace App\Commands;

use App\Services\ProposalService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * Scheduled job: a reminder task (HIGH, due on the expiry date) + notification for the owner of every sent proposal
 * whose "valid until" date is within Config\Documents::$proposalExpiryNoticeDays; once per validity date.
 * Nothing is cancelled automatically. Run once a day with the other daily jobs. Idempotent. Permanent command.
 */
class CheckProposals extends BaseCommand
{
    protected $group       = 'Invoicing';
    protected $name        = 'proposals:check';
    protected $description = 'Create reminders for sent proposals that expire soon (run daily).';
    protected $usage       = 'proposals:check';

    /**
     * @param array<int|string, string|null> $params Unused.
     *
     * @return int Exit code (0 = success).
     */
    public function run(array $params): int
    {
        try {
            $count = (new ProposalService())->checkExpiring();
        } catch (Throwable $e) {
            log_message('error', 'proposals:check failed: {message}', ['message' => $e->getMessage()]);
            CLI::error('Failed: ' . $e->getMessage());

            return EXIT_ERROR;
        }

        CLI::write(sprintf('Proposal expiry reminders: %d.', $count));

        return EXIT_SUCCESS;
    }
}
